<?php

use App\Domain\Game\Services\BoardFactory;
use App\Domain\Game\Services\GameEngine;
use App\Domain\Game\Services\MovementValidator;

function homeEntryBoard(): array
{
    return BoardFactory::forArms(4, [0 => 'yellow', 1 => 'blue', 2 => 'red', 3 => 'green']);
}

function homeEntryState(int $hostId = 1): array
{
    return GameEngine::initialState([
        1 => ['id' => 1, 'nickname' => 'Ana', 'color' => 'yellow', 'seat' => 0],
        2 => ['id' => 2, 'nickname' => 'Beto', 'color' => 'blue', 'seat' => 1],
        3 => ['id' => 3, 'nickname' => 'Cris', 'color' => 'red', 'seat' => 2],
        4 => ['id' => 4, 'nickname' => 'Dani', 'color' => 'green', 'seat' => 3],
    ], $hostId);
}

it('coloca la casilla de entrada junto al pasillo de cada color', function () {
    $board = homeEntryBoard();
    $validator = new MovementValidator($board);

    $labels = [];

    for ($seat = 0; $seat < 4; $seat++) {
        $index = $validator->ringCellFor($seat, $validator->entryProgress());
        $labels[] = $board['cells'][$index]['label'];
    }

    // Amarillo, azul, rojo y verde entran por la casilla contigua a su pasillo.
    expect($validator->entryProgress())->toBe(63)
        ->and($labels)->toBe([68, 17, 34, 51]);
});

it('entra al pasillo en la misma tirada al alcanzar la casilla de entrada', function () {
    $engine = new GameEngine(homeEntryBoard());

    $state = homeEntryState();
    $state['pieces']['1-0']['progress'] = 63; // amarillo en la entrada (68)
    $rolled = $engine->roll(1, $state);
    $moved = $engine->move('1-0', $rolled['state']);

    expect($moved['state']['pieces']['1-0']['progress'])->toBe(68)
        ->and($moved['state']['currentPlayerId'])->toBe(2);
});

it('entra al pasillo correcto para los cuatro colores sin dar otra vuelta', function (int $playerId, int $seat) {
    $engine = new GameEngine(homeEntryBoard());

    $state = homeEntryState($playerId);
    $state['currentPlayerId'] = $playerId;
    $state['currentTurnIndex'] = $seat;

    $pieceId = $playerId.'-0';
    $state['pieces'][$pieceId]['progress'] = 62; // una casilla antes de la entrada

    $rolled = $engine->roll(3, $state);
    $moved = $engine->move($pieceId, $rolled['state']);

    // 62 -> 63 (entrada), 63 -> 68 (pasillo) y 68 -> 69.
    expect($moved['state']['pieces'][$pieceId]['progress'])->toBe(69);
})->with([
    'amarillo' => [1, 0],
    'azul' => [2, 1],
    'rojo' => [3, 2],
    'verde' => [4, 3],
]);

it('resuelve la entrada al pasillo segun la tirada sin sobrepasar la meta', function () {
    $validator = new MovementValidator(homeEntryBoard());

    expect($validator->destination(63, 1))->toBe(68)
        ->and($validator->destination(63, 6))->toBe(73)
        ->and($validator->destination(63, 8))->toBe(75)
        ->and($validator->destination(63, 9))->toBe(76)
        ->and($validator->destination(62, 1))->toBe(63)
        ->and($validator->destination(62, 2))->toBe(68);
});

it('exige tirada exacta para llegar a la meta', function () {
    $engine = new GameEngine(homeEntryBoard());
    $state = homeEntryState();

    $state['pieces']['1-0']['progress'] = 74; // ultima casilla del pasillo
    $rolled = $engine->roll(2, $state);
    expect($rolled['state']['legalMoves'])->toBe([]);

    $rolled = $engine->roll(1, $state);
    $moved = $engine->move('1-0', $rolled['state']);
    expect($moved['state']['pieces']['1-0']['progress'])->toBe(75);
});

it('no permite sobrepasar la meta desde el pasillo', function () {
    $engine = new GameEngine(homeEntryBoard());
    $state = homeEntryState();

    $state['pieces']['1-0']['progress'] = 70;
    $rolled = $engine->roll(6, $state); // 76 > 75

    expect($rolled['state']['legalMoves'])->not->toContain('1-0');
});

it('recupera fichas antiguas en la zona muerta empujandolas al pasillo', function () {
    $validator = new MovementValidator(homeEntryBoard());

    expect($validator->destination(64, 1))->toBe(69)
        ->and($validator->destination(67, 4))->toBe(75)
        ->and($validator->destination(67, 5))->toBe(76);
});

it('no afecta al movimiento normal de otras fichas en el anillo', function () {
    $engine = new GameEngine(homeEntryBoard());
    $state = homeEntryState();

    $state['pieces']['1-0']['progress'] = 10;
    $rolled = $engine->roll(4, $state);
    $moved = $engine->move('1-0', $rolled['state']);

    expect($moved['state']['pieces']['1-0']['progress'])->toBe(14);
});
