<?php

use App\Domain\Game\Services\BoardFactory;
use App\Domain\Game\Services\BotStrategy;
use App\Domain\Game\Services\GameEngine;
use App\Domain\Game\Services\MovementValidator;

/**
 * @return array{board: array<string, mixed>, state: array<string, mixed>}
 */
function botScenario(): array
{
    $board = BoardFactory::forArms(4, [
        0 => 'yellow',
        1 => 'blue',
        2 => 'red',
        3 => 'green',
    ]);

    $state = GameEngine::initialState([
        1 => ['id' => 1, 'nickname' => 'Bot 1', 'color' => 'yellow', 'seat' => 0, 'isBot' => true],
        2 => ['id' => 2, 'nickname' => 'Ana', 'color' => 'blue', 'seat' => 1],
        3 => ['id' => 3, 'nickname' => 'Bot 2', 'color' => 'red', 'seat' => 2, 'isBot' => true],
        4 => ['id' => 4, 'nickname' => 'Bot 3', 'color' => 'green', 'seat' => 3, 'isBot' => true],
    ], 1);

    return ['board' => $board, 'state' => $state];
}

/** @param  array<string, mixed>  $state */
function botPlace(array &$state, int $playerId, int $slot, ?int $progress): void
{
    $state['pieces'][GameEngine::pieceId($playerId, $slot)]['progress'] = $progress;
}

/**
 * Prepara la tirada pendiente del bot y recalcula sus movimientos legales con
 * el mismo validador que usa el servidor.
 *
 * @param  array<string, mixed>  $state
 * @param  array<string, mixed>  $board
 */
function botPending(array &$state, int $playerId, int $roll, array $board): void
{
    $state['currentPlayerId'] = $playerId;
    $state['pendingRoll'] = $roll;
    $state['legalMoves'] = (new MovementValidator($board))->legalMoves(
        $roll,
        $state['pieces'],
        $playerId,
    );
}

it('saca una ficha de casa cuando la tirada es un cinco', function () {
    $env = botScenario();
    botPending($env['state'], 1, 5, $env['board']);

    $pieceId = (new BotStrategy)->choose($env['board'], $env['state']);

    expect($pieceId)->toStartWith('1-');
});

it('prefiere comer a una ficha rival antes que avanzar', function () {
    $env = botScenario();
    botPlace($env['state'], 1, 0, 10); // casilla interna 10
    botPlace($env['state'], 1, 1, 30);
    botPlace($env['state'], 2, 0, 62); // el azul cae en la casilla interna 11
    botPending($env['state'], 1, 1, $env['board']);

    $pieceId = (new BotStrategy)->choose($env['board'], $env['state']);

    expect($pieceId)->toBe('1-0');
});

it('prioriza la ficha que entra en meta con tirada exacta', function () {
    $env = botScenario();
    botPlace($env['state'], 1, 0, 74);
    botPlace($env['state'], 1, 1, 10);
    botPending($env['state'], 1, 1, $env['board']);

    $pieceId = (new BotStrategy)->choose($env['board'], $env['state']);

    expect($pieceId)->toBe('1-0');
});

it('prefiere entrar al pasillo propio antes que seguir en el anillo', function () {
    $env = botScenario();
    botPlace($env['state'], 1, 0, 60);
    botPlace($env['state'], 1, 1, 5);
    botPending($env['state'], 1, 5, $env['board']);

    $pieceId = (new BotStrategy)->choose($env['board'], $env['state']);

    expect($pieceId)->toBe('1-0');
});

it('solo devuelve fichas que el validador considera legales', function () {
    $env = botScenario();
    botPlace($env['state'], 1, 0, 10);
    botPlace($env['state'], 1, 1, 40);
    botPlace($env['state'], 1, 2, 63);

    foreach (range(1, 6) as $roll) {
        $state = $env['state'];
        botPending($state, 1, $roll, $env['board']);

        $pieceId = (new BotStrategy)->choose($env['board'], $state);

        expect($pieceId)->toBeIn($state['legalMoves']);
    }
});

it('devuelve null cuando no hay ningún movimiento legal', function () {
    $env = botScenario();
    botPending($env['state'], 1, 2, $env['board']);

    expect((new BotStrategy)->choose($env['board'], $env['state']))->toBeNull();
});
