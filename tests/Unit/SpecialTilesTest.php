<?php

use App\Domain\Game\Enums\SpecialTileType;
use App\Domain\Game\Exceptions\GameRuleViolation;
use App\Domain\Game\Services\BoardFactory;
use App\Domain\Game\Services\GameEngine;
use App\Domain\Game\Services\SpecialTileGenerator;

/**
 * Tablero mínimo con el reparto especial indicado: índice de anillo => tipo.
 *
 * @param  array<int, string>  $tiles
 * @return array<string, mixed>
 */
function stBoard(array $tiles): array
{
    $layout = [];

    foreach ($tiles as $index => $type) {
        $layout[] = ['index' => $index, 'type' => $type];
    }

    $board = BoardFactory::forArms(4, [0 => 'red', 1 => 'blue']);

    return BoardFactory::withSpecialTiles($board, $layout);
}

/**
 * @param  array<string, mixed>  $board
 * @return array<string, mixed>
 */
function stState(array $board, int $progress = 2, int $roll = 3): array
{
    $state = GameEngine::initialState([
        1 => ['id' => 1, 'nickname' => 'Ana', 'color' => 'red', 'seat' => 0],
        2 => ['id' => 2, 'nickname' => 'Beto', 'color' => 'blue', 'seat' => 1],
    ], 1);

    $state['pieces']['1-0']['progress'] = $progress;
    $state['pendingRoll'] = $roll;

    return $state;
}

/** @param  array<string, mixed>  $state */
function stEventTypes(array $outcome): array
{
    return array_column($outcome['events'], 'type');
}

it('reparte 12 casillas especiales sin tocar salidas ni seguras', function () {
    $board = BoardFactory::forArms(4, [0 => 'red']);
    $layout = (new SpecialTileGenerator)->generate($board, static fn (int $max): int => 0);

    expect($layout)->toHaveCount(12);

    $safe = array_map('intval', $board['safeCells']);
    $perArm = [];

    foreach ($layout as $tile) {
        expect(SpecialTileType::isValid($tile['type']))->toBeTrue()
            ->and(in_array($tile['index'], $safe, true))->toBeFalse()
            ->and($tile['index'] % 17)->not->toBe(0);

        $perArm[intdiv($tile['index'], 17)] = ($perArm[intdiv($tile['index'], 17)] ?? 0) + 1;
    }

    expect($perArm)->toHaveCount(4)
        ->and(array_values($perArm))->each->toBe(3);
});

it('aplica la trampa y retrocede las posiciones tiradas', function () {
    $board = stBoard([5 => 'trap']);
    $engine = new GameEngine($board);

    $outcome = $engine->move('1-0', stState($board));

    expect($outcome['state']['pieces']['1-0']['progress'])->toBe(2)
        ->and($outcome['state']['lastSpecial']['tile'])->toBe('trap')
        ->and($outcome['state']['currentPlayerId'])->toBe(2)
        ->and(stEventTypes($outcome))->toContain('special_tile');
});

it('concede una tirada adicional en la casilla turbo', function () {
    $board = stBoard([5 => 'turbo']);
    $engine = new GameEngine($board);

    $outcome = $engine->move('1-0', stState($board));

    expect($outcome['state']['pieces']['1-0']['progress'])->toBe(5)
        ->and($outcome['state']['currentPlayerId'])->toBe(1)
        ->and($outcome['state']['pendingRoll'])->toBeNull()
        ->and(stEventTypes($outcome))->toContain('extra_turn');
});

it('activa el escudo y bloquea el siguiente ataque', function () {
    $board = stBoard([5 => 'shield', 20 => 'attack']);
    $engine = new GameEngine($board);

    $shielded = $engine->move('1-0', stState($board));

    expect($shielded['state']['shields']['1'])->toBeTrue()
        ->and($shielded['state']['pieces']['1-0']['progress'])->toBe(5);

    // Beto cae en la casilla de ataque y elige la ficha protegida de Ana.
    $state = $shielded['state'];
    $state['currentPlayerId'] = 2;
    $state['currentTurnIndex'] = 1;
    $state['pieces']['2-0']['progress'] = 2; // seat 1: 17 + 3 = 20 (ataque)
    $state['pendingRoll'] = 1;

    $attacked = $engine->move('2-0', $state);

    expect($attacked['state']['pendingChoice']['type'])->toBe('attack');

    $resolved = $engine->resolveChoice('1-0', $attacked['state']);

    expect($resolved['state']['pieces']['1-0']['progress'])->toBe(5)
        ->and($resolved['state']['shields']['1'])->toBeFalse()
        ->and($resolved['state']['lastSpecial']['blocked'])->toBeTrue();
});

it('hace retroceder 3 casillas a la ficha atacada sin escudo', function () {
    $board = stBoard([5 => 'attack']);
    $engine = new GameEngine($board);

    $state = stState($board);
    $state['pieces']['2-0']['progress'] = 10;

    $attacked = $engine->move('1-0', $state);

    expect($attacked['state']['pendingChoice']['type'])->toBe('attack')
        ->and($attacked['state']['pendingChoice']['options'])->toContain('2-0');

    $resolved = $engine->resolveChoice('2-0', $attacked['state']);

    expect($resolved['state']['pieces']['2-0']['progress'])->toBe(7)
        ->and($resolved['state']['pieces']['1-0']['progress'])->toBe(5)
        ->and($resolved['state']['lastSpecial']['blocked'])->toBeFalse();
});

it('permite elegir avanzar o retroceder en la casilla sorpresa', function () {
    $board = stBoard([5 => 'surprise']);
    $engine = new GameEngine($board);

    $forward = $engine->move('1-0', stState($board));
    $forward = $engine->resolveChoice('forward', $forward['state']);

    expect($forward['state']['pieces']['1-0']['progress'])->toBe(8)
        ->and($forward['state']['pendingChoice'])->toBeNull()
        ->and($forward['state']['currentPlayerId'])->toBe(2);

    $back = $engine->move('1-0', stState($board));
    $back = $engine->resolveChoice('back', $back['state']);

    expect($back['state']['pieces']['1-0']['progress'])->toBe(2);
});

it('la estrella concede una recompensa aleatoria inyectable', function () {
    $board = stBoard([5 => 'star']);

    $advance = (new GameEngine($board, static fn (int $max): int => 0))
        ->move('1-0', stState($board));

    expect($advance['state']['pieces']['1-0']['progress'])->toBe(8)
        ->and($advance['state']['lastSpecial']['reward'])->toBe('advance');

    $shield = (new GameEngine($board, static fn (int $max): int => 1))
        ->move('1-0', stState($board));

    expect($shield['state']['shields']['1'])->toBeTrue()
        ->and($shield['state']['lastSpecial']['reward'])->toBe('shield');

    $extra = (new GameEngine($board, static fn (int $max): int => 2))
        ->move('1-0', stState($board));

    expect($extra['state']['currentPlayerId'])->toBe(1)
        ->and($extra['state']['lastSpecial']['reward'])->toBe('extra');
});

it('bloquea tirar o mover mientras hay una elección especial pendiente', function () {
    $board = stBoard([5 => 'surprise']);
    $engine = new GameEngine($board);

    $pending = $engine->move('1-0', stState($board));

    expect(fn () => $engine->roll(3, $pending['state']))
        ->toThrow(GameRuleViolation::class);
});
