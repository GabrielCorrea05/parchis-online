<?php

namespace App\Infrastructure\Broadcasting;

/**
 * El tablero clásico (68 casillas con coordenadas, casas y pasillos) ocupa
 * más de 11 KB, por encima del límite de 10 KB que Reverb y Pusher aplican a
 * cada mensaje. El tablero es inmutable durante toda la partida y la página ya
 * lo carga en su primera visita, así que los eventos solo envían el estado
 * mutable y el cliente conserva el tablero que ya tiene.
 */
final class BroadcastPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function withoutBoard(array $payload): array
    {
        unset($payload['board']);

        return $payload;
    }
}
