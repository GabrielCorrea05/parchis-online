<?php

use App\Domain\Game\Enums\Color;
use App\Domain\Game\Enums\GameStatus;
use App\Domain\Game\Services\BoardFactory;
use App\Domain\Game\Services\SpecialTileGenerator;
use App\Infrastructure\Broadcasting\GameStarted;
use App\Infrastructure\Broadcasting\HostChanged;
use App\Infrastructure\Broadcasting\PlayerJoined;
use App\Infrastructure\Broadcasting\PlayerLeft;
use App\Models\Game;
use App\Models\Player;
use App\Support\PlayerSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;

function newToken(): string
{
    return 'token-'.Str::random(32);
}

function makeGame(string $code = 'ABCD', GameStatus $status = GameStatus::Waiting): Game
{
    return Game::create(['code' => $code, 'status' => $status, 'version' => 0]);
}

function addPlayer(Game $game, string $nickname, string $color, string $token, bool $host = false): Player
{
    $maxSeat = $game->players()->max('seat');

    $player = $game->players()->create([
        'nickname' => $nickname,
        'color' => $color,
        'token_hash' => hash('sha256', $token),
        'is_host' => $host,
        'is_connected' => true,
        'seat' => $maxSeat === null ? 0 : $maxSeat + 1,
    ]);

    if ($host) {
        $game->update(['host_player_id' => $player->id]);
    }

    return $player;
}

function tokenFromResponse($response, string $code): string
{
    foreach ($response->baseResponse->headers->getCookies() as $cookie) {
        if ($cookie->getName() === PlayerSession::COOKIE_NAME) {
            $tokens = json_decode((string) $cookie->getValue(), true);

            return $tokens[$code] ?? '';
        }
    }

    throw new RuntimeException('No se encontró la cookie del token.');
}

it('crea una sala y convierte al creador en host', function () {
    Event::fake([PlayerJoined::class]);

    $response = $this->post('/rooms', ['nickname' => 'Ana', 'color' => 'red']);

    $game = Game::firstOrFail();
    $host = $game->players()->firstOrFail();
    $token = tokenFromResponse($response, $game->code);

    expect($game->code)->toHaveLength(4)
        ->and($game->status)->toBe(GameStatus::Waiting)
        ->and($game->players()->count())->toBe(1)
        ->and($host->is_host)->toBeTrue()
        ->and($game->host_player_id)->toBe($host->id)
        ->and($token)->not->toBeEmpty()
        ->and($host->token_hash)->toBe(hash('sha256', $token));

    $response->assertRedirect('/rooms/'.$game->code);
    Event::assertDispatched(PlayerJoined::class);
});

it('permite unirse a una sala existente que aún no ha empezado', function () {
    Event::fake([PlayerJoined::class]);

    $game = makeGame();
    addPlayer($game, 'Ana', 'red', newToken(), host: true);
    $token = newToken();

    $this->post("/rooms/{$game->code}/join", ['nickname' => 'Beto', 'color' => 'blue'])
        ->assertRedirect('/rooms/'.$game->code);

    expect($game->players()->count())->toBe(2)
        ->and($game->players()->where('color', 'blue')->exists())->toBeTrue();

    Event::assertDispatched(PlayerJoined::class);
});

it('el evento al unirse no suplanta la identidad del host en la sala', function () {
    Event::fake([PlayerJoined::class]);

    $game = makeGame();
    $host = addPlayer($game, 'Ana', 'red', newToken(), host: true);

    $this->post("/rooms/{$game->code}/join", ['nickname' => 'Beto', 'color' => 'blue'])
        ->assertRedirect("/rooms/{$game->code}");

    Event::assertDispatched(PlayerJoined::class, function (PlayerJoined $event) use ($host): bool {
        expect($event->room['players'])->toHaveCount(2)
            ->and($event->room['hostPlayerId'])->toBe($host->id)
            ->and($event->room['currentPlayerId'])->toBeNull()
            ->and($event->room['canStart'])->toBeFalse()
            ->and(array_column($event->room['players'], 'isYou'))->toBe([false, false])
            ->and($event->room)->not->toHaveKey('board')
            ->and(strlen(json_encode($event->broadcastWith(), JSON_THROW_ON_ERROR)))->toBeLessThan(10000);

        return true;
    });
});

it('rechaza unirse cuando la sala está llena', function () {
    $game = makeGame();
    $hostToken = newToken();
    addPlayer($game, 'Ana', 'red', $hostToken, host: true);

    foreach (array_slice(Color::values(), 1) as $index => $color) {
        addPlayer($game, "Jugador{$index}", $color, newToken());
    }

    expect($game->players()->count())->toBe(4);

    $this->post("/rooms/{$game->code}/join", ['nickname' => 'Quinto', 'color' => 'red'])
        ->assertSessionHasErrors('code');

    expect($game->players()->count())->toBe(4);
});

it('rechaza unirse cuando la partida ya ha empezado', function () {
    $game = makeGame(status: GameStatus::InProgress);
    addPlayer($game, 'Ana', 'red', newToken(), host: true);

    $this->post("/rooms/{$game->code}/join", ['nickname' => 'Beto', 'color' => 'blue'])
        ->assertSessionHasErrors('code');

    expect($game->players()->count())->toBe(1);
});

it('inicia la partida en solitario y rellena los asientos con tres bots', function () {
    $game = makeGame();
    $token = newToken();
    $host = addPlayer($game, 'Ana', 'red', $token, host: true);
    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $token], JSON_THROW_ON_ERROR));

    $this->post("/rooms/{$game->code}/start")->assertRedirect("/rooms/{$game->code}");

    $game->refresh();
    $players = $game->players()->get();

    expect($game->status)->toBe(GameStatus::InProgress)
        ->and($players)->toHaveCount(4)
        ->and($players->where('is_bot', true))->toHaveCount(3)
        ->and($players->where('is_bot', false))->toHaveCount(1)
        ->and($players->where('is_host', true)->first()?->id)->toBe($host->id)
        ->and($players->pluck('color')->unique())->toHaveCount(4)
        ->and($players->pluck('seat')->sort()->values()->all())->toBe([0, 1, 2, 3])
        ->and($game->state['currentPlayerId'])->toBe($host->id);
});

it('inicia la partida con dos humanos, dos bots y fija el tablero clásico de cuatro brazos', function () {
    Event::fake([GameStarted::class]);

    $game = makeGame();
    $token = newToken();
    addPlayer($game, 'Ana', 'red', $token, host: true);
    addPlayer($game, 'Beto', 'blue', newToken());
    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $token], JSON_THROW_ON_ERROR));

    $this->post("/rooms/{$game->code}/start")->assertRedirect("/rooms/{$game->code}");

    $game->refresh();

    expect($game->status)->toBe(GameStatus::InProgress)
        ->and($game->arms)->toBe(4)
        ->and($game->board_config['arms'])->toBe(4)
        ->and($game->board_config['occupiedArms'])->toBe([0, 1, 2, 3])
        ->and($game->board_config['safeCells'])->toHaveCount(12)
        ->and($game->players()->where('is_bot', true)->count())->toBe(2)
        ->and($game->started_at)->not->toBeNull();

    // Rojo sale por la 39 (brazo 2) y azul por la 22 (brazo 1).
    expect($game->players()->where('color', 'blue')->first()->seat)->toBe(1)
        ->and($game->players()->where('color', 'red')->first()->seat)->toBe(2);

    $state = $game->state;
    expect($state['currentPlayerId'])->toBe($game->host_player_id)
        ->and($state['turnOrder'][0])->toBe($game->host_player_id);

    Event::assertDispatched(GameStarted::class, function (GameStarted $event): bool {
        expect($event->room)->not->toHaveKey('board')
            ->and(strlen(json_encode($event->broadcastWith(), JSON_THROW_ON_ERROR)))->toBeLessThan(10000);

        return true;
    });
});

it('prioriza el token de la cabecera sobre la cookie compartida entre pestañas', function () {
    $game = makeGame();
    $hostToken = newToken();
    $guestToken = newToken();
    addPlayer($game, 'Ana', 'red', $hostToken, host: true);
    addPlayer($game, 'Beto', 'blue', $guestToken);

    $this->withUnencryptedCookie(
        PlayerSession::COOKIE_NAME,
        json_encode([$game->code => $hostToken], JSON_THROW_ON_ERROR),
    )->withHeader(PlayerSession::TOKEN_HEADER, $guestToken)
        ->post("/rooms/{$game->code}/start")
        ->assertRedirect("/rooms/{$game->code}")
        ->assertSessionHasErrors('start');

    expect($game->refresh()->status)->toBe(GameStatus::Waiting);
});

it('transfiere el rol de host cuando el host abandona la sala de espera', function () {
    Event::fake([PlayerLeft::class, HostChanged::class]);

    $game = makeGame();
    $hostToken = newToken();
    $host = addPlayer($game, 'Ana', 'red', $hostToken, host: true);
    $other = addPlayer($game, 'Beto', 'blue', newToken());
    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $hostToken], JSON_THROW_ON_ERROR));

    $this->post("/rooms/{$game->code}/leave")->assertRedirect('/');

    $game->refresh();

    expect($game->host_player_id)->toBe($other->id)
        ->and((bool) $other->refresh()->is_host)->toBeTrue()
        ->and($game->players()->count())->toBe(1)
        ->and($game->players()->first()->seat)->toBe(0);

    Event::assertDispatched(PlayerLeft::class);
    Event::assertDispatched(HostChanged::class);
});

it('usa siempre el tablero clásico de cuatro brazos para 2 a 4 jugadores', function () {
    expect(BoardFactory::armsForPlayers(2))->toBe(4)
        ->and(BoardFactory::armsForPlayers(3))->toBe(4)
        ->and(BoardFactory::armsForPlayers(4))->toBe(4);

    expect(fn () => BoardFactory::armsForPlayers(5))->toThrow(InvalidArgumentException::class)
        ->and(fn () => BoardFactory::armsForPlayers(6))->toThrow(InvalidArgumentException::class)
        ->and(fn () => BoardFactory::forArms(6))->toThrow(InvalidArgumentException::class);

    $board = BoardFactory::forArms(4, [0 => 'red', 1 => 'blue']);

    expect($board['cells'])->toHaveCount(68)
        ->and($board['safeCells'])->toBe([0, 7, 12, 17, 24, 29, 34, 41, 46, 51, 58, 63])
        ->and($board['cells'][0]['occupied'])->toBeTrue()
        ->and($board['cells'][34]['occupied'])->toBeFalse()
        ->and($board['armsDetail'][2]['occupied'])->toBeFalse()
        ->and($board['armsDetail'][2]['color'])->toBe('red');

    $classic = BoardFactory::forArms(4, [0 => 'red', 1 => 'yellow', 2 => 'blue', 3 => 'green']);

    expect($classic['safeCells'])->toHaveCount(12)
        ->and($classic['startIndices'])->toBe([0, 17, 34, 51])
        ->and(array_map(fn (int $index): int => $classic['cells'][$index]['label'], $classic['startIndices']))
        ->toBe([5, 22, 39, 56]);

    expect($classic['gridSize'])->toBe(19)
        ->and($classic['geometry'])->toBe('cross');
});

it('asienta a cada jugador según el color elegido', function () {
    expect(BoardFactory::colorOrder(4))->toBe(['yellow', 'blue', 'red', 'green'])
        ->and(fn () => BoardFactory::colorOrder(6))->toThrow(InvalidArgumentException::class)
        ->and(BoardFactory::seatAssignments(['red', 'yellow'], 4))->toBe([
            0 => ['seat' => 2, 'color' => 'red'],
            1 => ['seat' => 0, 'color' => 'yellow'],
        ]);

    $game = makeGame();
    $token = newToken();
    addPlayer($game, 'Ana', 'red', $token, host: true);
    addPlayer($game, 'Beto', 'yellow', newToken());
    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $token], JSON_THROW_ON_ERROR));

    $this->post("/rooms/{$game->code}/start")->assertRedirect();

    $game->refresh();

    expect($game->players()->where('color', 'yellow')->first()->seat)->toBe(0)
        ->and($game->players()->where('color', 'red')->first()->seat)->toBe(2)
        // El host conserva el primer turno aunque su asiento sea el 2.
        ->and($game->state['currentPlayerId'])->toBe($game->host_player_id);
});

it('muestra el color canónico del brazo vacío en la previsualización', function () {
    $game = makeGame();
    $token = newToken();
    addPlayer($game, 'Ana', 'blue', $token, host: true);
    addPlayer($game, 'Beto', 'green', newToken());
    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $token], JSON_THROW_ON_ERROR));

    $this->get("/rooms/{$game->code}")
        ->assertInertia(fn ($page) => $page
            ->component('Rooms/Waiting')
            ->where('room.board.arms', 4)
            ->where('room.board.safeCells', [0, 7, 12, 17, 24, 29, 34, 41, 46, 51, 58, 63])
            ->where('room.board.armsDetail.0.color', 'yellow')
            ->where('room.board.armsDetail.2.color', 'red'));
});

it('activa o desactiva las casillas especiales al crear la sala', function () {
    Event::fake([PlayerJoined::class]);

    $this->post('/rooms', [
        'nickname' => 'Ana',
        'color' => 'red',
        'specialTiles' => true,
    ])->assertRedirect();

    $enabled = Game::latest('id')->firstOrFail();

    expect($enabled->special_tiles_enabled)->toBeTrue()
        ->and($enabled->special_layout)->toHaveCount(12);

    $this->post('/rooms', [
        'nickname' => 'Beto',
        'color' => 'blue',
    ])->assertRedirect();

    $disabled = Game::latest('id')->firstOrFail();

    expect($disabled->special_tiles_enabled)->toBeFalse()
        ->and($disabled->special_layout)->toBeNull();
});

it('congela el reparto especial en el tablero al iniciar la partida', function () {
    Event::fake([GameStarted::class, PlayerJoined::class]);

    $game = makeGame('SP'.Str::upper(Str::random(2)));
    $token = newToken();
    addPlayer($game, 'Ana', 'red', $token, host: true);
    addPlayer($game, 'Beto', 'blue', newToken());

    $layout = (new SpecialTileGenerator)->generate(
        BoardFactory::forArms(4),
        static fn (int $max): int => 0,
    );

    $game->update([
        'special_tiles_enabled' => true,
        'special_layout' => $layout,
    ]);

    $this->withUnencryptedCookie(PlayerSession::COOKIE_NAME, json_encode([$game->code => $token], JSON_THROW_ON_ERROR));

    $this->get("/rooms/{$game->code}")
        ->assertInertia(fn ($page) => $page
            ->component('Rooms/Waiting')
            ->where('room.specialTilesEnabled', true)
            ->where('room.board.specialCells', fn ($cells) => count($cells) === 12));

    $this->post("/rooms/{$game->code}/start")->assertRedirect();

    $game->refresh();

    expect($game->board_config['specialCells'])->toHaveCount(12)
        ->and(collect($game->board_config['cells'])->whereNotNull('special'))->toHaveCount(12);
});
