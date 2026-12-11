<?php

namespace App\Domain\Game\Services;

/**
 * Heurística de los bots. No conoce Laravel: recibe el tablero y el snapshot
 * del motor y devuelve una ficha legal de `legalMoves`.
 *
 * Prioriza terminar, capturar y entrar al pasillo; después premia las casillas
 * seguras y el avance, y penaliza aterrizar donde un rival puede comer.
 */
final class BotStrategy
{
    private const WEIGHT_GOAL = 5000.0;

    private const WEIGHT_CAPTURE = 900.0;

    private const WEIGHT_HALLWAY = 350.0;

    private const WEIGHT_EXIT = 55.0;

    private const WEIGHT_SAFE = 60.0;

    private const WEIGHT_THREAT = 70.0;

    private const WEIGHT_ESCAPE = 40.0;

    /**
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, entryOffset?: int}  $board
     * @param  array<string, mixed>  $state
     */
    public function choose(array $board, array $state): ?string
    {
        $roll = $state['pendingRoll'] ?? null;

        if (! is_numeric($roll)) {
            return null;
        }

        $roll = (int) $roll;
        $playerId = (int) ($state['currentPlayerId'] ?? 0);
        $rawPieces = $state['pieces'] ?? null;

        if ($playerId <= 0 || ! is_array($rawPieces)) {
            return null;
        }

        /** @var array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}> $pieces */
        $pieces = $rawPieces;

        $movement = new MovementValidator($board);
        $captures = new CaptureResolver($board);

        $legalMoves = $this->legalMoves($state, $movement, $roll, $pieces, $playerId);

        if ($legalMoves === []) {
            return null;
        }

        $bestId = null;
        $bestScore = -INF;

        foreach ($legalMoves as $pieceId) {
            $piece = $pieces[$pieceId] ?? null;

            if (! is_array($piece) || (int) $piece['playerId'] !== $playerId) {
                continue;
            }

            $from = $piece['progress'] === null ? null : (int) $piece['progress'];
            $to = $from === null ? 0 : $movement->destination($from, $roll);

            if ($to > $movement->goal()) {
                continue;
            }

            $score = $this->score(
                $board,
                $pieces,
                $movement,
                $captures,
                $playerId,
                $piece,
                $from,
                $to,
            );

            if ($bestId === null || $score > $bestScore) {
                $bestId = $pieceId;
                $bestScore = $score;
            }
        }

        return $bestId;
    }

    /**
     * Elige la opción de una casilla sorpresa o el objetivo de una casilla de
     * ataque. Los bots usan la misma autoridad que los humanos: solo eligen
     * entre las opciones que ya calculó el motor.
     *
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, entryOffset?: int}  $board
     * @param  array<string, mixed>  $state
     */
    public function chooseSpecial(array $board, array $state): ?string
    {
        $pending = $state['pendingChoice'] ?? null;

        if (! is_array($pending)) {
            return null;
        }

        $type = (string) ($pending['type'] ?? '');
        $pieceId = (string) ($pending['pieceId'] ?? '');

        if ($type === 'surprise') {
            $piece = $state['pieces'][$pieceId] ?? null;

            if (! is_array($piece) || ! is_int($piece['progress'])) {
                return null;
            }

            $movement = new MovementValidator($board);
            $forward = $movement->destination((int) $piece['progress'], 3);

            return $forward <= $movement->goal() ? 'forward' : 'back';
        }

        if ($type === 'attack') {
            $options = array_values(array_filter(
                array_map('strval', (array) ($pending['options'] ?? [])),
                static fn (string $id): bool => $id !== '',
            ));

            $best = null;
            $bestProgress = -1;

            foreach ($options as $id) {
                $piece = $state['pieces'][$id] ?? null;

                if (! is_array($piece) || ! is_int($piece['progress'])) {
                    continue;
                }

                if ((int) $piece['progress'] > $bestProgress) {
                    $best = $id;
                    $bestProgress = (int) $piece['progress'];
                }
            }

            return $best ?? ($options[0] ?? null);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}>  $pieces
     * @return list<string>
     */
    private function legalMoves(
        array $state,
        MovementValidator $movement,
        int $roll,
        array $pieces,
        int $playerId,
    ): array {
        $candidates = $state['legalMoves'] ?? null;
        $legal = [];

        if (is_array($candidates)) {
            foreach ($candidates as $candidate) {
                if (is_string($candidate)) {
                    $legal[] = $candidate;
                }
            }
        }

        return $legal === [] ? $movement->legalMoves($roll, $pieces, $playerId) : $legal;
    }

    /**
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, entryOffset?: int}  $board
     * @param  array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}>  $pieces
     * @param  array{id: string, playerId: int, seat: int, slot: int, progress: int|null}  $piece
     */
    private function score(
        array $board,
        array $pieces,
        MovementValidator $movement,
        CaptureResolver $captures,
        int $playerId,
        array $piece,
        ?int $from,
        int $to,
    ): float {
        $ringCells = $movement->ringCells();
        $goal = $movement->goal();

        // El avance bruto desempata entre movimientos parecidos.
        $score = (float) ($to - ($from ?? 0));

        if ($from === null) {
            $score += self::WEIGHT_EXIT;
        }

        if ($to >= $goal) {
            $score += self::WEIGHT_GOAL;
        } elseif ($to >= $ringCells) {
            // Entrar al pasillo propio deja la ficha a salvo de capturas.
            $score += $from !== null && $from < $ringCells
                ? self::WEIGHT_HALLWAY
                : 20.0;
        }

        // Simula la captura sobre una copia para no mutar el estado real.
        $preview = $pieces;
        $captured = $captures->resolve(
            $preview,
            $playerId,
            (int) $piece['seat'],
            $to,
            $from,
        );
        // `resolve` ya devuelve a casa a los rivales comidos; la ficha que
        // mueve el bot no influye en `threatsTo` porque se filtra por jugador.
        $score += count($captured) * self::WEIGHT_CAPTURE;

        $cell = $movement->ringCellFor((int) $piece['seat'], $to);

        if ($cell !== null) {
            $safeCells = array_map('intval', $board['safeCells'] ?? []);

            if (in_array($cell, $safeCells, true)) {
                $score += self::WEIGHT_SAFE;
            } else {
                $threats = $this->threatsTo($board, $preview, $movement, (int) $piece['seat'], $to, $playerId);
                $score -= $threats * self::WEIGHT_THREAT;

                if ($from !== null) {
                    $currentThreats = $this->threatsTo($board, $pieces, $movement, (int) $piece['seat'], $from, $playerId);

                    if ($currentThreats > $threats) {
                        $score += ($currentThreats - $threats) * self::WEIGHT_ESCAPE;
                    }
                }
            }
        }

        // Sesgo mínimo hacia la ficha más adelantada cuando todo lo demás empata.
        return $score + ($to / 1000);
    }

    /**
     * Cuenta las fichas rivales que podrían caer sobre `targetProgress` en su
     * próximo turno. Ya se descuentan las que la tirada actual capturaría.
     *
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, entryOffset?: int}  $board
     * @param  array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}>  $pieces
     */
    private function threatsTo(
        array $board,
        array $pieces,
        MovementValidator $movement,
        int $seat,
        int $targetProgress,
        int $playerId,
    ): int {
        $cell = $movement->ringCellFor($seat, $targetProgress);

        if ($cell === null) {
            return 0;
        }

        $safeCells = array_map('intval', $board['safeCells'] ?? []);

        if (in_array($cell, $safeCells, true)) {
            return 0;
        }

        $goal = $movement->goal();
        $threats = 0;

        foreach ($pieces as $rival) {
            if ((int) $rival['playerId'] === $playerId || $rival['progress'] === null) {
                continue;
            }

            $progress = (int) $rival['progress'];

            if ($progress >= $movement->ringCells()) {
                continue;
            }

            for ($step = 1; $step <= 6; $step++) {
                $destination = $movement->destination($progress, $step);

                if ($destination > $goal) {
                    continue;
                }

                if ($movement->ringCellFor((int) $rival['seat'], $destination) === $cell) {
                    $threats++;
                    break;
                }
            }
        }

        return $threats;
    }
}
