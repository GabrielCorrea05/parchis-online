<?php

use App\Application\Game\Services\GameService;
use App\Domain\Game\Enums\GameStatus;
use App\Domain\Game\Services\DiceRoller;
use App\Infrastructure\Dice\FakeDiceRoller;
use App\Models\Game;
use App\Models\Player;
use App\Support\PlayerSession;
use Illuminate\Support\Str;

function btToken(): string
{
    return 'bt-'.Str::random(32);
}

/**
 * @param  list<string>  $humanColors
 * @return array{game: Game, host: Player, token: string}
 */
function btWaitingGame(array $humanColors): array
{
    $game = Game::create([
        'code' => 'BT'.Str::upper(Str::random(2)),
        'status' => GameStatus::Waiting,
        'version' => 0,
    ]);

    $host = null;
    $token = '';

    foreach (array_values($humanColors) as $index => $color) {
        $current = btToken();

        $player = $game->players()->create([
            'nickname' => "Humano {$index}",
            'color' => $color,
            'token_hash' => hash('sha256', $current),
            'is_host' => $index === 0,
            'is_connected' => true,
            'seat' => $index,
        ]);

        if ($index === 0) {
            $host = $player;
            $token = $current;
        }
    }

    $game->update(['host_player_id' => $host?->id]);

    /** @var Player $host */
    return ['game' => $game, 'host' => $host, 'token' => $token];
}

it('rellena los asientos libres con bots hasta cuatro jugadores', function (int $humans) {
    $colors = array_slice(['yellow', 'blue', 'red', 'green'], 0, $humans);
    $data = btWaitingGame($colors);

    app(GameService::class)->start($data['game'], $data['host']);

    $game = $data['game']->refresh();
    $players = $game->players()->get();

    expect($players)->toHaveCount(4)
        ->and($players->where('is_bot', true))->toHaveCount(4 - $humans)
        ->and($players->where('is_bot', false))->toHaveCount($humans)
        ->and($players->pluck('color')->unique())->toHaveCount(4)
        ->and($players->pluck('seat')->sort()->values()->all())->toBe([0, 1, 2, 3])
        ->and($game->state['currentPlayerId'])->toBe($data['host']->id)
        ->and($game->board_config['occupiedArms'])->toBe([0, 1, 2, 3]);

    foreach ($players->where('is_bot', true) as $bot) {
        expect($bot->nickname)->toStartWith('Bot ')
            ->and($bot->is_connected)->toBeTrue()
            ->and($bot->is_host)->toBeFalse();
    }
})->with([1, 2, 3, 4]);

it('juega los turnos de los bots sin intervención humana', function () {
    app()->bind(DiceRoller::class, fn () => new FakeDiceRoller([5, 5, 1, 1]));

    $data = btWaitingGame(['red']);
    app(GameService::class)->start($data['game'], $data['host']);

    $game = $data['game']->refresh();

    $this->withHeader(PlayerSession::TOKEN_HEADER, $data['token'])
        ->postJson("/api/games/{$game->code}/roll")
        ->assertOk()
        ->assertJsonPath('pendingRoll', 5)
        ->assertJsonPath('currentPlayerId', $data['host']->id);

    $moved = $this->withHeader(PlayerSession::TOKEN_HEADER, $data['token'])
        ->postJson("/api/games/{$game->code}/moves", ['pieceId' => "{$data['host']->id}-0"])
        ->assertOk()
        ->assertJsonPath('currentPlayerId', $data['host']->id)
        ->json();

    // Host 5, bot amarillo 5, bot azul 1 sin movimiento, bot verde 1 sin movimiento.
    expect($moved['state']['totalRolls'])->toBe(4);

    $yellow = $game->players()->where('color', 'yellow')->firstOrFail();

    expect($yellow->is_bot)->toBeTrue()
        ->and($moved['state']['pieces']["{$yellow->id}-0"]['progress'])->toBe(0);
});

it('desbloquea un turno de bot al sondear el snapshot', function () {
    app()->bind(DiceRoller::class, fn () => new FakeDiceRoller([5, 1, 1]));

    $data = btWaitingGame(['red']);
    app(GameService::class)->start($data['game'], $data['host']);

    $game = $data['game']->refresh();
    $yellow = $game->players()->where('color', 'yellow')->firstOrFail();

    $state = $game->state;
    $state['currentPlayerId'] = (int) $yellow->id;
    $state['currentTurnIndex'] = (int) array_search((int) $yellow->id, $state['turnOrder'], true);
    $state['pendingRoll'] = null;
    $state['legalMoves'] = [];
    $game->update(['state' => $state]);

    $this->withHeader(PlayerSession::TOKEN_HEADER, $data['token'])
        ->getJson("/api/games/{$game->code}")
        ->assertOk()
        ->assertJsonPath('currentPlayerId', $data['host']->id)
        ->assertJsonPath('state.totalRolls', 3);

    $game->refresh();

    expect($game->state['pieces']["{$yellow->id}-0"]['progress'])->toBe(0);
});
