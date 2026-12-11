<?php

namespace App\Domain\Game\Services;

use App\Domain\Game\Exceptions\GameRuleViolation;

/**
 * Motor autoritativo del juego.
 *
 * Clase pura: recibe la configuración del tablero y un snapshot, y devuelve
 * snapshots nuevos + eventos de dominio. No depende de Laravel, HTTP ni Reverb.
 *
 * Además del parchís clásico resuelve las casillas especiales opcionales. El
 * único punto donde se usa azar es la recompensa de la casilla estrella; la
 * función aleatoria se puede inyectar para que los tests sean deterministas.
 */
final class GameEngine
{
    private readonly MovementValidator $movement;

    private readonly CaptureResolver $captures;

    private readonly WinnerResolver $winner;

    private readonly int $goal;

    /** @var array<int, string> Índice de anillo => tipo de casilla especial. */
    private readonly array $specialCells;

    /** @var \Closure(int): int */
    private readonly \Closure $random;

    /**
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, specialCells?: list<array{index: int, type: string}>}  $board
     * @param  callable(int): int|null  $random
     */
    public function __construct(array $board, ?callable $random = null)
    {
        $this->movement = new MovementValidator($board);
        $this->captures = new CaptureResolver($board);
        $this->goal = $this->movement->goal();
        $this->winner = new WinnerResolver($this->goal);
        $this->specialCells = $this->specialMap($board);
        $this->random = $random === null
            ? static fn (int $max): int => random_int(0, $max - 1)
            : \Closure::fromCallable($random);
    }

    /**
     * @param  array<int, array{id: int, nickname: string, color: string, seat: int, isConnected?: bool, isBot?: bool}>  $players
     * @param  list<int>|null  $turnOrder  Si se entrega, se respeta; si no, empieza el host y sigue el seat.
     * @return array<string, mixed>
     */
    public static function initialState(
        array $players,
        int $hostPlayerId,
        ?array $turnOrder = null,
    ): array {
        $playersById = [];
        $seats = [];
        $shields = [];

        foreach ($players as $player) {
            $playersById[$player['id']] = [
                'id' => $player['id'],
                'nickname' => $player['nickname'],
                'color' => $player['color'],
                'seat' => $player['seat'],
                'isConnected' => $player['isConnected'] ?? true,
                'isBot' => $player['isBot'] ?? false,
            ];
            $seats[$player['id']] = $player['seat'];
            $shields[(string) $player['id']] = false;
        }

        $order = $turnOrder;

        if ($order === null || $order === []) {
            $order = [$hostPlayerId];

            foreach ($players as $player) {
                if ($player['id'] !== $hostPlayerId) {
                    $order[] = $player['id'];
                }
            }

            usort($order, function (int $a, int $b) use ($hostPlayerId, $seats): int {
                if ($a === $hostPlayerId) {
                    return -1;
                }
                if ($b === $hostPlayerId) {
                    return 1;
                }

                return ($seats[$a] ?? 0) <=> ($seats[$b] ?? 0);
            });
        }

        $pieces = [];

        foreach ($players as $player) {
            for ($slot = 0; $slot < 4; $slot++) {
                $id = self::pieceId((int) $player['id'], $slot);
                $pieces[$id] = [
                    'id' => $id,
                    'playerId' => (int) $player['id'],
                    'seat' => (int) $player['seat'],
                    'slot' => $slot,
                    'progress' => null, // null = casa
                ];
            }
        }

        $captures = [];
        foreach ($players as $player) {
            $captures[(string) $player['id']] = 0;
        }

        return [
            'players' => $playersById,
            'pieces' => $pieces,
            'turnOrder' => $order,
            'currentTurnIndex' => 0,
            'currentPlayerId' => (int) $order[0],
            'consecutiveSixes' => 0,
            'pendingRoll' => null,
            'legalMoves' => [],
            'dice' => [
                'last' => null,
                'history' => [],
            ],
            'turns' => 0,
            'totalRolls' => 0,
            'captures' => $captures,
            'shields' => $shields,
            'pendingChoice' => null,
            'specialSeq' => 0,
            'lastSpecial' => null,
            'status' => 'in_progress',
            'winnerPlayerId' => null,
            'result' => null,
        ];
    }

    public static function pieceId(int $playerId, int $slot): string
    {
        return "{$playerId}-{$slot}";
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{state: array<string, mixed>, events: list<array<string, mixed>>}
     */
    public function roll(int $value, array $state): array
    {
        $this->assertPlayable($state);

        if (($state['pendingChoice'] ?? null) !== null) {
            throw new GameRuleViolation('Resuelve el efecto de la casilla especial antes de tirar.');
        }

        if ($state['pendingRoll'] !== null) {
            throw new GameRuleViolation('Mueve la ficha de la tirada anterior antes de volver a tirar.');
        }

        if ($value < 1 || $value > 6) {
            throw new GameRuleViolation('La tirada debe estar entre 1 y 6.');
        }

        $events = [];

        $state = $this->skipDisconnected($state);
        $playerId = (int) $state['currentPlayerId'];

        $consecutive = $value === 6 ? (int) $state['consecutiveSixes'] + 1 : 0;

        $state['dice']['last'] = $value;
        $state['dice']['history'][] = [
            'playerId' => $playerId,
            'value' => $value,
            'turn' => (int) $state['turns'] + 1,
            'consecutiveSixes' => $consecutive,
        ];
        $state['consecutiveSixes'] = $consecutive;
        $state['turns'] = (int) $state['turns'] + 1;
        $state['totalRolls'] = (int) $state['totalRolls'] + 1;

        $events[] = [
            'type' => 'dice_rolled',
            'playerId' => $playerId,
            'value' => $value,
            'consecutiveSixes' => $consecutive,
        ];

        // Tercer 6 consecutivo: se consume sin mover y se pasa el turno.
        if ($consecutive === 3) {
            $state['pendingRoll'] = null;
            $state['legalMoves'] = [];
            $events[] = [
                'type' => 'third_six',
                'playerId' => $playerId,
            ];

            return ['state' => $this->advanceTurn($state, $events), 'events' => $events];
        }

        $legal = $this->movement->legalMoves($value, $state['pieces'], $playerId);

        // Sin movimiento legal se pasa el turno, incluso si ha salido un 6.
        if ($legal === []) {
            $state['pendingRoll'] = null;
            $state['legalMoves'] = [];
            $events[] = [
                'type' => 'no_legal_move',
                'playerId' => $playerId,
                'value' => $value,
            ];

            return ['state' => $this->advanceTurn($state, $events), 'events' => $events];
        }

        $state['pendingRoll'] = $value;
        $state['legalMoves'] = $legal;

        return ['state' => $state, 'events' => $events];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array{state: array<string, mixed>, events: list<array<string, mixed>>}
     */
    public function move(string $pieceId, array $state): array
    {
        $this->assertPlayable($state);

        if (($state['pendingChoice'] ?? null) !== null) {
            throw new GameRuleViolation('Resuelve el efecto de la casilla especial antes de mover.');
        }

        if ($state['pendingRoll'] === null) {
            throw new GameRuleViolation('No hay ninguna tirada pendiente de mover.');
        }

        $roll = (int) $state['pendingRoll'];
        $playerId = (int) $state['currentPlayerId'];

        $this->movement->assertLegal($pieceId, $roll, $state['pieces'], $playerId);

        $events = [];
        $piece = $state['pieces'][$pieceId];
        $from = $piece['progress'];
        $to = $from === null ? 0 : $this->movement->destination((int) $from, $roll);

        $state['pieces'][$pieceId]['progress'] = $to;

        if ($from === null) {
            $events[] = [
                'type' => 'piece_out',
                'pieceId' => $pieceId,
                'playerId' => $playerId,
                'cell' => $this->movement->ringCellFor((int) $piece['seat'], $to),
            ];
        } else {
            $events[] = [
                'type' => 'piece_moved',
                'pieceId' => $pieceId,
                'playerId' => $playerId,
                'from' => (int) $from,
                'to' => $to,
                'cell' => $this->movement->ringCellFor((int) $piece['seat'], $to),
            ];
        }

        $captured = $this->captures->resolve(
            $state['pieces'],
            $playerId,
            (int) $piece['seat'],
            $to,
            $from,
        );

        if ($captured !== []) {
            $state['captures'][(string) $playerId] = (int) ($state['captures'][(string) $playerId] ?? 0) + count($captured);
            $events[] = [
                'type' => 'capture',
                'playerId' => $playerId,
                'captured' => $captured,
            ];
        }

        $state['pendingRoll'] = null;
        $state['legalMoves'] = [];

        $extraTurn = $roll === 6;
        $tile = $this->tileAt((int) $piece['seat'], $to, $from);

        if ($tile !== null) {
            $resolution = $this->triggerTile($tile, $state, $pieceId, $from, $to, $roll, $events);

            if ($resolution['pending']) {
                return ['state' => $state, 'events' => $events];
            }

            $extraTurn = $extraTurn || $resolution['extra'];
        }

        return $this->conclude($state, $playerId, $extraTurn, $events);
    }

    /**
     * Resuelve una elección pendiente de una casilla sorpresa o de ataque.
     *
     * @param  array<string, mixed>  $state
     * @return array{state: array<string, mixed>, events: list<array<string, mixed>>}
     */
    public function resolveChoice(string $choice, array $state): array
    {
        $this->assertPlayable($state);

        $pending = $state['pendingChoice'] ?? null;

        if (! is_array($pending)) {
            throw new GameRuleViolation('No hay ningún efecto especial pendiente.');
        }

        $playerId = (int) $state['currentPlayerId'];

        if ((int) ($pending['playerId'] ?? 0) !== $playerId) {
            throw new GameRuleViolation('El efecto especial no corresponde al jugador activo.');
        }

        $type = (string) ($pending['type'] ?? '');
        $pieceId = (string) ($pending['pieceId'] ?? '');
        $extraTurn = (bool) ($pending['extraTurn'] ?? false);
        $tile = (string) ($pending['tile'] ?? $type);
        $events = [];

        if (! isset($state['pieces'][$pieceId])) {
            throw new GameRuleViolation('La ficha del efecto especial ya no existe.');
        }

        if ($type === 'surprise') {
            $progress = $state['pieces'][$pieceId]['progress'];

            if (! is_int($progress)) {
                throw new GameRuleViolation('La ficha del efecto especial no está en el tablero.');
            }

            if ($choice === 'forward') {
                $destination = $this->effectForward($progress, 3);

                if ($destination === null) {
                    $message = 'Casilla sorpresa: avanzar 3 te pasaría de la meta, así que no te mueves.';
                    $destination = $progress;
                } else {
                    $message = 'Casilla sorpresa: avanzas 3 casillas.';
                }
            } elseif ($choice === 'back') {
                $destination = $this->effectBackward($progress, 3);
                $message = 'Casilla sorpresa: retrocedes 3 casillas.';
            } else {
                throw new GameRuleViolation('La elección de la casilla sorpresa no es válida.');
            }

            $state['pieces'][$pieceId]['progress'] = $destination;

            $this->pushSpecial($state, $events, [
                'tile' => 'surprise',
                'playerId' => $playerId,
                'pieceId' => $pieceId,
                'choice' => $choice,
                'from' => $progress,
                'to' => $destination,
                'message' => $message,
            ]);
        } elseif ($type === 'attack') {
            $options = array_map('strval', (array) ($pending['options'] ?? []));

            if (! in_array($choice, $options, true)) {
                throw new GameRuleViolation('Esa ficha no es un objetivo válido del ataque.');
            }

            $target = $state['pieces'][$choice] ?? null;

            if (! is_array($target) || (int) $target['playerId'] === $playerId) {
                throw new GameRuleViolation('Esa ficha no es un objetivo válido del ataque.');
            }

            $targetPlayerId = (int) $target['playerId'];

            if (($state['shields'][(string) $targetPlayerId] ?? false) === true) {
                $state['shields'][(string) $targetPlayerId] = false;
                $message = 'El escudo de '.$this->nickname($state, $targetPlayerId).' bloquea el ataque.';

                $this->pushSpecial($state, $events, [
                    'tile' => 'attack',
                    'playerId' => $playerId,
                    'pieceId' => $pieceId,
                    'targetPieceId' => $choice,
                    'targetPlayerId' => $targetPlayerId,
                    'blocked' => true,
                    'message' => $message,
                ]);
            } else {
                $from = (int) $target['progress'];
                $to = $this->effectBackward($from, 3);
                $state['pieces'][$choice]['progress'] = $to;
                $message = '¡Ataque! La ficha de '.$this->nickname($state, $targetPlayerId).' retrocede 3 casillas.';

                $this->pushSpecial($state, $events, [
                    'tile' => 'attack',
                    'playerId' => $playerId,
                    'pieceId' => $pieceId,
                    'targetPieceId' => $choice,
                    'targetPlayerId' => $targetPlayerId,
                    'blocked' => false,
                    'from' => $from,
                    'to' => $to,
                    'message' => $message,
                ]);
            }
        } else {
            throw new GameRuleViolation('El efecto especial pendiente no es válido.');
        }

        $state['pendingChoice'] = null;
        $state['legalMoves'] = [];

        return $this->conclude($state, $playerId, $extraTurn, $events);
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<array{playerId: int, nickname: string, color: string, seat: int, pieces_meta: int, progress_total: int, captures: int}>
     */
    public function ranking(array $state): array
    {
        $ranking = $this->winner->rank($state['pieces'], $state['players']);

        foreach ($ranking as &$entry) {
            $entry['captures'] = (int) ($state['captures'][(string) $entry['playerId']] ?? 0);
        }
        unset($entry);

        return $ranking;
    }

    /**
     * Aplica el efecto de la casilla recién pisada.
     *
     * @param  array<string, mixed>  $state
     * @param  list<array<string, mixed>>  $events
     * @return array{pending: bool, extra: bool}
     */
    private function triggerTile(
        string $tile,
        array &$state,
        string $pieceId,
        ?int $from,
        int $to,
        int $roll,
        array &$events,
    ): array {
        $playerId = (int) $state['currentPlayerId'];
        $base = [
            'tile' => $tile,
            'playerId' => $playerId,
            'pieceId' => $pieceId,
            'from' => $from,
            'to' => $to,
        ];

        if ($tile === 'trap') {
            $back = $this->effectBackward($to, $roll);
            $state['pieces'][$pieceId]['progress'] = $back;
            $this->pushSpecial($state, $events, array_merge($base, [
                'to' => $back,
                'message' => "Casilla trampa: retrocedes {$roll} casillas.",
            ]));

            return ['pending' => false, 'extra' => false];
        }

        if ($tile === 'turbo') {
            $this->pushSpecial($state, $events, array_merge($base, [
                'message' => 'Casilla turbo: obtienes un movimiento adicional, vuelve a tirar.',
            ]));

            return ['pending' => false, 'extra' => true];
        }

        if ($tile === 'shield') {
            $state['shields'][(string) $playerId] = true;
            $this->pushSpecial($state, $events, array_merge($base, [
                'message' => 'Casilla escudo: tu próxima ficha atacada quedará protegida.',
            ]));

            return ['pending' => false, 'extra' => false];
        }

        if ($tile === 'star') {
            return $this->applyStarReward($state, $pieceId, $base, $events);
        }

        if ($tile === 'surprise') {
            $state['pendingChoice'] = [
                'type' => 'surprise',
                'tile' => 'surprise',
                'playerId' => $playerId,
                'pieceId' => $pieceId,
                'options' => ['forward', 'back'],
                'extraTurn' => $roll === 6,
            ];
            $this->pushSpecial($state, $events, array_merge($base, [
                'message' => 'Casilla sorpresa: elige avanzar o retroceder 3 casillas.',
            ]));

            return ['pending' => true, 'extra' => false];
        }

        if ($tile === 'attack') {
            $targets = $this->attackOptions($state, $playerId);

            if ($targets === []) {
                $this->pushSpecial($state, $events, array_merge($base, [
                    'message' => 'Casilla ataque, pero no hay ninguna ficha rival a la que atacar.',
                ]));

                return ['pending' => false, 'extra' => false];
            }

            $state['pendingChoice'] = [
                'type' => 'attack',
                'tile' => 'attack',
                'playerId' => $playerId,
                'pieceId' => $pieceId,
                'options' => $targets,
                'extraTurn' => $roll === 6,
            ];
            $this->pushSpecial($state, $events, array_merge($base, [
                'message' => 'Casilla ataque: elige una ficha rival para hacerla retroceder 3 casillas.',
            ]));

            return ['pending' => true, 'extra' => false];
        }

        return ['pending' => false, 'extra' => false];
    }

    /**
     * La estrella concede una recompensa aleatoria: avanzar, escudo o tirada extra.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $base
     * @param  list<array<string, mixed>>  $events
     * @return array{pending: bool, extra: bool}
     */
    private function applyStarReward(
        array &$state,
        string $pieceId,
        array $base,
        array &$events,
    ): array {
        $rewards = ['advance', 'shield', 'extra'];
        $next = $this->random;
        $reward = $rewards[((int) $next(count($rewards))) % count($rewards)];
        $playerId = (int) $state['currentPlayerId'];
        $extra = false;

        if ($reward === 'advance') {
            $from = (int) $state['pieces'][$pieceId]['progress'];
            $to = $this->effectForward($from, 3);

            if ($to === null) {
                $message = '¡Casilla estrella! La recompensa era avanzar, pero no puedes pasarte de la meta.';
                $to = $from;
            } else {
                $state['pieces'][$pieceId]['progress'] = $to;
                $message = '¡Casilla estrella! Avanzas 3 casillas extra.';
            }

            $base = array_merge($base, ['from' => $from, 'to' => $to]);
        } elseif ($reward === 'shield') {
            $state['shields'][(string) $playerId] = true;
            $message = '¡Casilla estrella! Obtienes un escudo contra el próximo ataque.';
        } else {
            $extra = true;
            $message = '¡Casilla estrella! Vuelves a tirar.';
        }

        $this->pushSpecial($state, $events, array_merge($base, [
            'reward' => $reward,
            'message' => $message,
        ]));

        return ['pending' => false, 'extra' => $extra];
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function attackOptions(array $state, int $playerId): array
    {
        $options = [];

        foreach ($state['pieces'] as $id => $piece) {
            if ((int) $piece['playerId'] === $playerId || $piece['progress'] === null) {
                continue;
            }

            if ((int) $piece['progress'] >= $this->goal) {
                continue;
            }

            $options[] = (string) $id;
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  list<array<string, mixed>>  $events
     * @param  array<string, mixed>  $data
     */
    private function pushSpecial(array &$state, array &$events, array $data): void
    {
        $sequence = (int) ($state['specialSeq'] ?? 0) + 1;
        $state['specialSeq'] = $sequence;

        $special = array_merge(['id' => $sequence], $data);
        $state['lastSpecial'] = $special;
        $events[] = array_merge(['type' => 'special_tile'], $special);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  list<array<string, mixed>>  $events
     * @return array{state: array<string, mixed>, events: list<array<string, mixed>>}
     */
    private function conclude(array &$state, int $playerId, bool $extraTurn, array &$events): array
    {
        if ($this->hasWon($state['pieces'], $playerId)) {
            $state['status'] = 'finished';
            $state['winnerPlayerId'] = $playerId;
            $state['result'] = $this->makeResult($state, $playerId);
            $events[] = [
                'type' => 'game_finished',
                'playerId' => $playerId,
                'result' => $state['result'],
            ];

            return ['state' => $state, 'events' => $events];
        }

        // Victoria antes que turno extra: si llegamos aquí, el 6 o el turbo
        // conceden otra tirada antes de pasar el turno.
        if ($extraTurn) {
            $events[] = [
                'type' => 'extra_turn',
                'playerId' => $playerId,
            ];

            return ['state' => $state, 'events' => $events];
        }

        return ['state' => $this->advanceTurn($state, $events), 'events' => $events];
    }

    private function effectForward(int $progress, int $steps): ?int
    {
        $destination = $this->movement->destination($progress, $steps);

        return $destination > $this->goal ? null : $destination;
    }

    private function effectBackward(int $progress, int $steps): int
    {
        // Las fichas del pasillo nunca vuelven a la zona muerta del anillo.
        if ($progress >= $this->movement->ringCells()) {
            return max($this->movement->ringCells(), $progress - $steps);
        }

        return max(0, $progress - $steps);
    }

    /**
     * @param  array<string, mixed>  $board
     * @return array<int, string>
     */
    private function specialMap(array $board): array
    {
        $map = [];

        foreach ((array) ($board['specialCells'] ?? []) as $tile) {
            if (is_array($tile) && isset($tile['index'], $tile['type'])) {
                $map[(int) $tile['index']] = (string) $tile['type'];
            }
        }

        return $map;
    }

    private function tileAt(int $seat, int $progress, ?int $from): ?string
    {
        if ($from === null || $this->specialCells === []) {
            return null;
        }

        $cell = $this->movement->ringCellFor($seat, $progress);

        if ($cell === null) {
            return null;
        }

        return $this->specialCells[$cell] ?? null;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function nickname(array $state, int $playerId): string
    {
        $player = $state['players'][$playerId] ?? null;

        return is_array($player) ? (string) ($player['nickname'] ?? '—') : '—';
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function assertPlayable(array $state): void
    {
        if (($state['status'] ?? null) !== 'in_progress') {
            throw new GameRuleViolation('La partida no está en curso.');
        }
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function skipDisconnected(array $state): array
    {
        $order = $state['turnOrder'];
        $total = count($order);

        for ($checked = 0; $checked < $total; $checked++) {
            $playerId = (int) $state['currentPlayerId'];

            if (($state['players'][$playerId]['isConnected'] ?? true) === true) {
                break;
            }

            $state['consecutiveSixes'] = 0;
            $this->moveIndex($state);
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    private function advanceTurn(array &$state, array &$events): array
    {
        $previousId = (int) $state['currentPlayerId'];
        $order = $state['turnOrder'];
        $total = count($order);

        for ($checked = 0; $checked < $total; $checked++) {
            $this->moveIndex($state);
            $candidate = (int) $state['currentPlayerId'];

            if (($state['players'][$candidate]['isConnected'] ?? true) === true) {
                break;
            }
        }

        $state['consecutiveSixes'] = 0;

        if ((int) $state['currentPlayerId'] !== $previousId) {
            $events[] = [
                'type' => 'turn_advanced',
                'fromPlayerId' => $previousId,
                'playerId' => (int) $state['currentPlayerId'],
            ];
        }

        return $state;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function moveIndex(array &$state): void
    {
        $total = count($state['turnOrder']);

        if ($total === 0) {
            return;
        }

        $state['currentTurnIndex'] = ((int) $state['currentTurnIndex'] + 1) % $total;
        $state['currentPlayerId'] = (int) $state['turnOrder'][$state['currentTurnIndex']];
    }

    /**
     * @param  array<string, array{playerId: int, progress: int|null}>  $pieces
     */
    private function hasWon(array $pieces, int $playerId): bool
    {
        $inGoal = 0;

        foreach ($pieces as $piece) {
            if ($piece['playerId'] === $playerId
                && $piece['progress'] !== null
                && $piece['progress'] >= $this->goal) {
                $inGoal++;
            }
        }

        return $inGoal === 4;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function makeResult(array $state, int $winnerPlayerId): array
    {
        $ranking = $this->ranking($state);
        $totalCaptures = 0;

        foreach ($state['captures'] as $count) {
            $totalCaptures += (int) $count;
        }

        return [
            'winnerPlayerId' => $winnerPlayerId,
            'ranking' => $ranking,
            'turns' => (int) $state['turns'],
            'total_rolls' => (int) $state['totalRolls'],
            'total_captures' => $totalCaptures,
            'captures_by_player' => $state['captures'],
        ];
    }
}
