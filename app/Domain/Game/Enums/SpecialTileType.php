<?php

namespace App\Domain\Game\Enums;

/**
 * Casillas especiales opcionales inspiradas en los tableros de fiesta.
 *
 * Son una capa adicional sobre el parchís clásico: el motor sigue aplicando
 * las mismas reglas de movimiento, captura y victoria, y solo añade un efecto
 * cuando una ficha cae exactamente sobre una de estas casillas.
 */
enum SpecialTileType: string
{
    case Star = 'star';
    case Surprise = 'surprise';
    case Turbo = 'turbo';
    case Trap = 'trap';
    case Shield = 'shield';
    case Attack = 'attack';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $type): string => $type->value, self::cases());
    }

    public static function isValid(string $value): bool
    {
        return self::tryFrom($value) !== null;
    }
}
