<?php

namespace App\Domain\Game\Services;

use App\Domain\Game\Exceptions\GameRuleViolation;

/**
 * Reglas de movimiento puras. No conoce Laravel, HTTP ni Reverb.
 */
final class MovementValidator
{
    private readonly int $ringCells;

    /** Último progress que sigue en el anillo; el siguiente ya es columna. */
    private readonly int $entryProgress;

    private readonly int $goal;

    /**
     * @param  array{arms: int, cellsPerArm: int, homeLength: int, safeCells?: list<int>, startIndices?: list<int>, entryOffset?: int}  $board
     */
    public function __construct(private readonly array $board)
    {
        $this->ringCells = (int) $board['arms'] * (int) $board['cellsPerArm'];
        $entryOffset = (int) ($board['entryOffset'] ?? 12);
        $this->entryProgress = $this->ringCells - ((int) $board['cellsPerArm'] - $entryOffset);
        $this->goal = $this->ringCells + (int) $board['homeLength'];
    }

    public function goal(): int
    {
        return $this->goal;
    }

    public function entryProgress(): int
    {
        return $this->entryProgress;
    }

    public function ringCells(): int
    {
        return $this->ringCells;
    }

    /**
     * @param  array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}>  $pieces
     * @return list<string>
     */
    public function legalMoves(int $roll, array $pieces, int $playerId): array
    {
        $legal = [];

        foreach ($pieces as $piece) {
            if ($piece['playerId'] !== $playerId) {
                continue;
            }

            $progress = $piece['progress'];

            // Casa: solo se sale con un 5, a progress = 0.
            if ($progress === null) {
                if ($roll === 5) {
                    $legal[] = $piece['id'];
                }

                continue;
            }

            // Meta: las fichas terminadas ya no se mueven.
            if ($progress >= $this->goal) {
                continue;
            }

            $destination = $this->destination((int) $progress, $roll);

            // No se puede pasar de largo: la meta exige tirada exacta.
            if ($destination <= $this->goal) {
                $legal[] = $piece['id'];
            }
        }

        return $legal;
    }

    /**
     * Calcula el progress de destino aplicando la entrada al pasillo.
     *
     * El anillo llega hasta entryProgress (la casilla de entrada al pasillo
     * propio). El siguiente paso salta la zona muerta del anillo (las 4 casillas
     * entre la entrada y la salida propia) y entra directamente en la columna.
     */
    public function destination(int $progress, int $roll): int
    {
        $destination = $progress + $roll;

        // Si ya estaba en columna/meta, no hay transición de entrada.
        if ($progress >= $this->ringCells) {
            return $destination;
        }

        // Zona muerta heredada de estados antiguos (64..67): se interpreta como
        // pasos ya dados dentro del pasillo, de modo que la ficha nunca vuelve
        // al anillo exterior.
        if ($progress > $this->entryProgress) {
            return $this->ringCells + ($progress - $this->entryProgress - 1) + $roll;
        }

        if ($destination > $this->entryProgress) {
            $destination += $this->ringCells - 1 - $this->entryProgress;
        }

        return $destination;
    }

    /**
     * @param  array<string, array{id: string, playerId: int, seat: int, slot: int, progress: int|null}>  $pieces
     */
    public function assertLegal(string $pieceId, int $roll, array $pieces, int $playerId): void
    {
        if (! isset($pieces[$pieceId])) {
            throw new GameRuleViolation('Esa ficha no existe.');
        }

        if ($pieces[$pieceId]['playerId'] !== $playerId) {
            throw new GameRuleViolation('Esa ficha no pertenece al jugador activo.');
        }

        if (! in_array($pieceId, $this->legalMoves($roll, $pieces, $playerId), true)) {
            throw new GameRuleViolation('Movimiento ilegal para la tirada actual.');
        }
    }

    /**
     * Índice del anillo que ocupa una ficha, o null si está en casa/columna/meta.
     */
    public function ringCellFor(int $seat, int $progress): ?int
    {
        if ($progress < 0 || $progress > $this->entryProgress) {
            return null;
        }

        $start = $this->board['startIndices'][$seat] ?? $seat * (int) $this->board['cellsPerArm'];

        return ((int) $start + $progress) % $this->ringCells;
    }
}
