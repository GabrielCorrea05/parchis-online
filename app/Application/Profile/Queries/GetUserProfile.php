<?php

namespace App\Application\Profile\Queries;

use App\Models\Game;
use App\Models\Player;
use App\Models\User;
use Illuminate\Support\Collection;

final class GetUserProfile
{
    /**
     * @return array{
     *     stats: array{gamesPlayed: int, gamesWon: int, winRate: int},
     *     history: array<int, array{code: string, won: bool, playerCount: int, durationSeconds: int, finishedAt: string|null, color: string}>
     * }
     */
    public function handle(User $user): array
    {
        /** @var Collection<int, Player> $players */
        $players = Player::query()
            ->with(['game.result', 'game.players'])
            ->where('user_id', $user->id)
            ->where('is_bot', false)
            ->get()
            ->filter(fn (Player $player): bool => $player->game instanceof Game && $player->game->isFinished())
            ->sortByDesc(fn (Player $player): int => (int) ($player->game?->finished_at?->getTimestamp() ?? 0))
            ->values();

        $played = $players->count();
        $won = $players->filter(
            fn (Player $player): bool => (int) $player->game?->winner_player_id === (int) $player->id,
        )->count();

        $history = $players->map(function (Player $player): array {
            $game = $player->game;

            return [
                'code' => (string) $game?->code,
                'won' => (int) $game?->winner_player_id === (int) $player->id,
                'playerCount' => $game?->players->count() ?? 0,
                'durationSeconds' => (int) ($game?->result?->duration_seconds),
                'finishedAt' => $game?->finished_at?->toJSON(),
                'color' => (string) $player->color,
            ];
        })->values()->all();

        return [
            'stats' => [
                'gamesPlayed' => $played,
                'gamesWon' => $won,
                'winRate' => $played > 0 ? (int) round($won * 100 / $played) : 0,
            ],
            'history' => $history,
        ];
    }
}
