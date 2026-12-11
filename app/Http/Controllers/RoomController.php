<?php

namespace App\Http\Controllers;

use App\Application\Game\Exceptions\GameActionRejected;
use App\Application\Game\Queries\GetRoomView;
use App\Application\Game\Services\GameService;
use App\Application\Game\Services\RoomCodeGenerator;
use App\Domain\Game\Enums\GameStatus;
use App\Domain\Game\Services\BoardFactory;
use App\Domain\Game\Services\SpecialTileGenerator;
use App\Http\Requests\CreateRoomRequest;
use App\Http\Requests\JoinRoomRequest;
use App\Infrastructure\Broadcasting\BroadcastPayload;
use App\Infrastructure\Broadcasting\GameStarted;
use App\Infrastructure\Broadcasting\HostChanged;
use App\Infrastructure\Broadcasting\PlayerJoined;
use App\Infrastructure\Broadcasting\PlayerLeft;
use App\Models\Game;
use App\Models\Player;
use App\Support\PlayerSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class RoomController extends Controller
{
    public function __construct(
        private readonly GetRoomView $getRoomView,
        private readonly GameService $games,
        private readonly RoomCodeGenerator $codes,
        private readonly SpecialTileGenerator $specialTiles,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Welcome', [
            'colors' => $this->colorOptions(BoardFactory::armsForPlayers(2)),
            'maxPlayers' => config('parchis.max_players'),
        ]);
    }

    public function store(CreateRoomRequest $request): RedirectResponse
    {
        $arms = BoardFactory::armsForPlayers(2);

        if (! $this->isColorForArms((string) $request->validated('color'), $arms)) {
            return back()->withErrors(['color' => 'En el tablero de 4 brazos elige amarillo, azul, rojo o verde.']);
        }

        $code = $this->generateCode();
        $token = PlayerSession::generateToken();
        $userId = Auth::id();
        $specialTiles = (bool) ($request->validated('specialTiles') ?? false);
        $specialLayout = $specialTiles
            ? $this->specialTiles->generate(BoardFactory::forArms($arms))
            : null;

        $game = DB::transaction(function () use ($request, $code, $token, $userId, $specialTiles, $specialLayout): Game {
            $game = Game::create([
                'code' => $code,
                'status' => GameStatus::Waiting,
                'version' => 0,
                'special_tiles_enabled' => $specialTiles,
                'special_layout' => $specialLayout,
            ]);

            $host = $this->addPlayer(
                $game,
                $request->validated('nickname'),
                $request->validated('color'),
                $token,
                true,
                $userId === null ? null : (int) $userId,
            );

            $game->host_player_id = $host->id;
            $game->save();

            return $game;
        });

        $host = $game->players()->firstOrFail();
        PlayerSession::remember($host, $token);

        $this->announce(PlayerJoined::class, $code, $game, "{$host->nickname} ha creado la sala.");

        return to_route('rooms.show', $code);
    }

    public function show(string $code): Response
    {
        $game = $this->findGame($code);
        $player = PlayerSession::playerFor($game);

        if ($player === null) {
            $prospectiveArms = BoardFactory::armsForPlayers(min($game->players()->count() + 1, config('parchis.max_players')));

            return Inertia::render('Rooms/Join', [
                'code' => $game->code,
                'colors' => $this->colorOptions($prospectiveArms),
                'maxPlayers' => config('parchis.max_players'),
            ]);
        }

        return Inertia::render('Rooms/Waiting', [
            'room' => $this->roomView($game, $player),
            'playerToken' => PlayerSession::tokenFor($game->code),
        ]);
    }

    public function join(JoinRoomRequest $request, string $code): RedirectResponse
    {
        $game = $this->findGame($code);
        $token = PlayerSession::generateToken();
        $userId = Auth::id();

        if (! $game->isWaiting()) {
            return back()->withErrors(['code' => 'La partida ya ha empezado.']);
        }

        if ($game->players()->count() >= config('parchis.max_players')) {
            return back()->withErrors(['code' => 'La sala está llena.']);
        }

        $prospectiveArms = BoardFactory::armsForPlayers($game->players()->count() + 1);

        if (! $this->isColorForArms((string) $request->validated('color'), $prospectiveArms)) {
            return back()->withErrors(['color' => 'Con este número de jugadores esa salida no existe en el tablero.']);
        }

        $player = DB::transaction(function () use ($game, $request, $token, $userId): Player {
            $fresh = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();

            if (! $fresh->isWaiting()) {
                throw ValidationException::withMessages(['code' => 'La partida ya ha empezado.']);
            }

            if ($fresh->players()->count() >= config('parchis.max_players')) {
                throw ValidationException::withMessages(['code' => 'La sala está llena.']);
            }

            return $this->addPlayer(
                $fresh,
                $request->validated('nickname'),
                $request->validated('color'),
                $token,
                false,
                $userId === null ? null : (int) $userId,
            );
        });

        PlayerSession::remember($player, $token);

        $game->refresh();
        $this->announce(PlayerJoined::class, $game->code, $game, "{$player->nickname} se ha unido a la sala.");

        return to_route('rooms.show', $game->code);
    }

    public function leave(string $code): RedirectResponse
    {
        $game = $this->findGame($code);
        $player = PlayerSession::playerFor($game);

        if ($player === null) {
            return to_route('home');
        }

        $wasHost = false;
        $nickname = $player->nickname;

        DB::transaction(function () use ($game, $player, &$wasHost): void {
            $fresh = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            $current = $fresh->players()->find($player->id);

            if ($current === null) {
                return;
            }

            $wasHost = $fresh->host_player_id === $current->id;
            $current->delete();

            foreach ($fresh->players()->orderBy('seat')->get() as $index => $remaining) {
                $remaining->update(['seat' => $index, 'is_host' => false]);
            }

            if ($wasHost) {
                $newHost = $fresh->players()->where('is_bot', false)->orderBy('seat')->first();

                if ($newHost !== null) {
                    $fresh->update(['host_player_id' => $newHost->id]);
                    $newHost->update(['is_host' => true]);
                } else {
                    $fresh->update(['host_player_id' => null]);
                }
            }
        });

        PlayerSession::forget($game->code);
        $game->refresh();

        $this->announce(PlayerLeft::class, $game->code, $game, "{$nickname} ha salido de la sala.");

        if ($wasHost) {
            $newHost = $game->players()->where('is_bot', false)->orderBy('seat')->first();
            $message = $newHost !== null
                ? "{$newHost->nickname} es el nuevo host."
                : 'No quedan jugadores en la sala.';
            $this->announce(HostChanged::class, $game->code, $game, $message);
        }

        return to_route('home');
    }

    public function start(string $code): RedirectResponse
    {
        $game = $this->findGame($code);
        $player = PlayerSession::playerFor($game);

        if ($player === null || ! $player->isHostOf($game)) {
            // Nunca abort(403) desde una ruta solo POST: Inertia seguiría la
            // respuesta como GET y el navegador acabaría en una 404.
            return to_route('rooms.show', $game->code)
                ->withErrors(['start' => 'Solo el host puede iniciar la partida.']);
        }

        if (! $game->isWaiting()) {
            return to_route('rooms.show', $game->code)
                ->withErrors(['start' => 'La partida ya está iniciada.']);
        }

        $playerCount = $game->players()->count();

        // Con bots de relleno basta un humano para empezar (1 + 3, 2 + 2…).
        if ($playerCount < 1 || $playerCount > config('parchis.max_players')) {
            return to_route('rooms.show', $game->code)
                ->withErrors(['start' => 'La sala no tiene jugadores.']);
        }

        try {
            $outcome = $this->games->start($game, $player);
        } catch (GameActionRejected $exception) {
            return to_route('rooms.show', $game->code)
                ->withErrors(['start' => $exception->getMessage()]);
        }

        $game->refresh();
        $game->load('players');

        $this->announce(
            GameStarted::class,
            $game->code,
            $game,
            "¡Partida iniciada! Tablero fijado con {$outcome['snapshot']['arms']} brazos.",
        );

        $this->dispatchBroadcasts($outcome['broadcasts']);

        return to_route('rooms.show', $game->code);
    }

    private function findGame(string $code): Game
    {
        return Game::where('code', strtoupper($code))->firstOrFail();
    }

    private function addPlayer(Game $game, string $nickname, string $color, string $token, bool $isHost = false, ?int $userId = null): Player
    {
        if ($game->players()->where('color', $color)->exists()) {
            throw ValidationException::withMessages(['color' => 'Ese color ya está ocupado en la sala.']);
        }

        $maxSeat = $game->players()->max('seat');

        return $game->players()->create([
            'user_id' => $userId,
            'nickname' => $nickname,
            'color' => $color,
            'token_hash' => hash('sha256', $token),
            'is_host' => $isHost,
            'is_connected' => true,
            'seat' => $maxSeat === null ? 0 : $maxSeat + 1,
        ]);
    }

    /** @return array<string, mixed> */
    private function roomView(Game $game, ?Player $player): array
    {
        return $this->getRoomView->handle($game, $player)->toArray();
    }

    /**
     * La sala ya está persistida cuando se emite el evento: si Reverb no está
     * disponible, se registra el fallo pero no se rompe la acción del usuario.
     *
     * El payload es neutro: no se personaliza para quien ejecuta la acción.
     * Cada pestaña re-personaliza `isYou`, `currentPlayerId` y `canStart` con
     * su propio token, así el host no pierde el botón «Empezar partida» cuando
     * entra otro jugador.
     */
    private function announce(string $event, string $code, Game $game, string $message): void
    {
        try {
            $event::dispatch(
                $code,
                BroadcastPayload::withoutBoard($this->roomView($game, null)),
                $message,
            );
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** @param  list<object>  $events */
    private function dispatchBroadcasts(array $events): void
    {
        foreach ($events as $event) {
            try {
                event($event);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
    }

    private function generateCode(): string
    {
        return $this->codes->generate();
    }

    private function isColorForArms(string $color, int $arms): bool
    {
        return in_array($color, BoardFactory::colorOrder($arms), true);
    }

    /** @return list<array{name: string, hex: string}> */
    private function colorOptions(int $arms): array
    {
        $palette = config('parchis.colors');
        $options = [];

        foreach (BoardFactory::colorOrder($arms) as $name) {
            $options[] = [
                'name' => $name,
                'hex' => (string) ($palette[$name] ?? '#64748b'),
            ];
        }

        return $options;
    }
}
