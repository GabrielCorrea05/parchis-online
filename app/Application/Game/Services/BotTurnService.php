<?php

namespace App\Application\Game\Services;

use App\Application\Game\Exceptions\ActionConflictException;
use App\Application\Game\Exceptions\GameActionRejected;
use App\Application\Game\Queries\GetGameSnapshot;
use App\Domain\Game\Services\BotStrategy;
use App\Models\Game;
use App\Models\Player;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Juega de forma síncrona todos los turnos de bots consecutivos.
 *
 * Se invoca justo después de una acción humana (o de un sondeo del snapshot),
 * de modo que el servidor sigue siendo la única autoridad y no hace falta un
 * worker de colas ni un temporizador externo.
 */
final class BotTurnService
{
    /**
     * Con un humano siempre en la mesa, entre dos turnos suyos caben como
     * máximo tres bots con tiradas extra por seises. Este tope solo evita
     * bucles patológicos si el estado quedara corrupto.
     */
    private const MAX_ACTIONS = 240;

    public function __construct(
        private readonly GameService $games,
        private readonly BotStrategy $strategy,
        private readonly GetGameSnapshot $snapshots,
    ) {}

    /**
     * @return array{snapshot: array<string, mixed>|null, broadcasts: list<object>}
     */
    public function advance(Game $game, ?Player $viewer = null): array
    {
        /** @var list<object> $broadcasts */
        $broadcasts = [];
        $actions = 0;

        while ($actions < self::MAX_ACTIONS) {
            $game->refresh();

            if (! $game->isInProgress() || ! is_array($game->state)) {
                break;
            }

            $state = $game->state;
            $bot = $this->currentBot($game, (int) ($state['currentPlayerId'] ?? 0));

            if ($bot === null) {
                break;
            }

            try {
                if (($state['pendingChoice'] ?? null) !== null) {
                    $board = GameBoard::forEngine($game->board_config);
                    $choice = $this->strategy->chooseSpecial($board, $state);

                    if ($choice === null) {
                        Log::warning('Bot sin elección válida para una casilla especial.', [
                            'game_id' => $game->id,
                            'player_id' => $bot->id,
                        ]);

                        break;
                    }

                    $outcome = $this->games->choose($game, $bot, $choice, null);
                } elseif (($state['pendingRoll'] ?? null) === null) {
                    $outcome = $this->games->roll($game, $bot, null);
                } else {
                    $board = GameBoard::forEngine($game->board_config);
                    $pieceId = $this->strategy->choose($board, $state);

                    if ($pieceId === null) {
                        Log::warning('Bot sin movimiento legal pese a tener tirada pendiente.', [
                            'game_id' => $game->id,
                            'player_id' => $bot->id,
                        ]);

                        break;
                    }

                    $outcome = $this->games->move($game, $bot, $pieceId, null);
                }
            } catch (ActionConflictException|GameActionRejected $exception) {
                // Otro proceso (otra pestaña, otro sondeo) ganó la carrera por
                // el mismo turno. No es un fallo: el cliente se resincroniza.
                Log::debug('Turno de bot interrumpido por concurrencia.', [
                    'game_id' => $game->id,
                    'player_id' => $bot->id,
                    'message' => $exception->getMessage(),
                ]);

                break;
            } catch (Throwable $exception) {
                // Una acción de bot nunca debe romper la respuesta al humano.
                report($exception);
                break;
            }

            foreach ($outcome['broadcasts'] as $broadcast) {
                $broadcasts[] = $broadcast;
            }

            $actions++;
        }

        if ($actions === 0) {
            return ['snapshot' => null, 'broadcasts' => []];
        }

        $game->refresh();

        return [
            'snapshot' => $this->snapshots->handle($game->load('players'), $viewer)->toArray(),
            'broadcasts' => $broadcasts,
        ];
    }

    private function currentBot(Game $game, int $playerId): ?Player
    {
        if ($playerId <= 0) {
            return null;
        }

        return $game->players()
            ->whereKey($playerId)
            ->where('is_bot', true)
            ->first();
    }
}
