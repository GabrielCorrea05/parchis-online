<?php

namespace App\Domain\Game\Services;

use App\Domain\Game\Enums\SpecialTileType;
use InvalidArgumentException;

/**
 * Reparte las casillas especiales de una partida.
 *
 * El reparto es aleatorio pero equilibrado: cada brazo recibe el mismo número
 * de casillas y nunca se ocupa una salida ni una casilla segura. La semilla o
 * la función aleatoria se puede inyectar para que los tests sean deterministas.
 */
final class SpecialTileGenerator
{
    /**
     * @param  array<string, mixed>  $board
     * @param  callable(int): int|null  $random  Recibe un máximo y devuelve 0..máximo-1.
     * @return list<array{index: int, type: string}>
     */
    public function generate(array $board, ?callable $random = null): array
    {
        $random ??= static fn (int $max): int => random_int(0, $max - 1);

        $config = config('parchis.special_tiles', []);
        $perArm = max(0, (int) ($config['per_arm'] ?? 3));
        $types = array_values(array_filter(
            array_map('strval', (array) ($config['types'] ?? [])),
            static fn (string $type): bool => SpecialTileType::isValid($type),
        ));

        if ($types === []) {
            throw new InvalidArgumentException('No hay tipos de casilla especial configurados.');
        }

        $arms = max(1, (int) ($board['arms'] ?? 1));
        $cellsPerArm = max(1, (int) ($board['cellsPerArm'] ?? 1));
        $safe = array_map('intval', $board['safeCells'] ?? []);

        $selected = [];

        for ($arm = 0; $arm < $arms; $arm++) {
            $eligible = [];

            for ($offset = 0; $offset < $cellsPerArm; $offset++) {
                $index = ($arm * $cellsPerArm) + $offset;

                // La salida (offset 0) y las seguras nunca albergan efectos.
                if ($offset === 0 || in_array($index, $safe, true)) {
                    continue;
                }

                $eligible[] = $index;
            }

            $eligible = $this->shuffle($eligible, $random);

            foreach (array_slice($eligible, 0, $perArm) as $index) {
                $selected[] = $index;
            }
        }

        $total = count($selected);

        if ($total === 0) {
            return [];
        }

        $pool = [];

        while (count($pool) < $total) {
            $pool = [...$pool, ...$types];
        }

        $pool = array_slice($this->shuffle($pool, $random), 0, $total);

        $layout = [];

        foreach ($selected as $position => $index) {
            $layout[] = [
                'index' => (int) $index,
                'type' => (string) $pool[$position],
            ];
        }

        usort($layout, static fn (array $a, array $b): int => $a['index'] <=> $b['index']);

        return $layout;
    }

    /**
     * Fisher-Yates con una función aleatoria inyectable.
     *
     * @template T
     *
     * @param  array<int, T>  $items
     * @param  callable(int): int  $random
     * @return array<int, T>
     */
    private function shuffle(array $items, callable $random): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = (int) $random($i + 1);

            if ($j < 0 || $j > $i) {
                $j = 0;
            }

            if ($j !== $i) {
                [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
            }
        }

        return $items;
    }
}
