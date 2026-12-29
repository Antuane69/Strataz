<?php

namespace App\Services;

use App\Models\GamePick;
use App\Models\NflGame;

class PickSettlementService
{
    public function settle(NflGame $game): void
    {
        if (! $game->isFinal()) {
            return;
        }

        $home = data_get($game->scores, 'home.total');
        $away = data_get($game->scores, 'away.total');

        GamePick::where('result', '!=', 'retrospective')->whereHas('gameAnalysis', fn ($query) => $query->where('nfl_game_id', $game->id)->where('generated_at', '<', $game->kickoff_at))
            ->chunkById(100, function ($picks) use ($game, $home, $away): void {
                foreach ($picks as $pick) {
                    if ($game->status === 'CANC') {
                        $result = 'void';
                    } elseif (! in_array($game->status, ['FT', 'AOT'], true) || ! is_numeric($home) || ! is_numeric($away)) {
                        $result = 'unresolved';
                    } elseif ($pick->type === 'parlay') {
                        $results = collect($pick->legs ?? [])->map(fn (array $leg): string => $this->outcome($leg, (int) $home, (int) $away));
                        $result = $results->contains('lost') ? 'lost' : ($results->isNotEmpty() && $results->every(fn ($value): bool => $value === 'won') ? 'won' : 'unresolved');
                    } else {
                        $result = $this->outcome($pick->only(['market', 'selection', 'line']), (int) $home, (int) $away);
                    }

                    if ($pick->result !== $result) {
                        $pick->update(['result' => $result, 'settled_at' => now()]);
                    }
                }
            });
    }

    private function outcome(array $leg, int $home, int $away): string
    {
        $side = $leg['selection'];
        $line = $leg['line'] ?? null;
        if ($leg['market'] === 'moneyline' && in_array($side, ['home', 'away'], true)) {
            $margin = $side === 'home' ? $home - $away : $away - $home;
        } elseif ($leg['market'] === 'spread' && in_array($side, ['home', 'away'], true) && is_numeric($line)) {
            $margin = ($side === 'home' ? $home - $away : $away - $home) + $line;
        } elseif ($leg['market'] === 'total' && in_array($side, ['over', 'under'], true) && is_numeric($line)) {
            $margin = $side === 'over' ? $home + $away - $line : $line - $home - $away;
        } else {
            return 'unresolved';
        }

        return $margin > 0 ? 'won' : ($margin < 0 ? 'lost' : 'push');
    }

    public function summary(): array
    {
        $picks = GamePick::with('gameAnalysis:id,nfl_game_id,generated_at')
            ->where('result', '!=', 'retrospective')
            ->whereHas('gameAnalysis', fn ($query) => $query->whereHas('nflGame', fn ($game) => $game->whereColumn('game_analyses.generated_at', '<', 'nfl_games.kickoff_at')))
            ->orderBy('id')->get()->unique(fn (GamePick $pick): string => $pick->gameAnalysis->nfl_game_id.'|'.$pick->fingerprint);

        $summarize = function ($group): array {
            $won = $group->where('result', 'won')->count();
            $lost = $group->where('result', 'lost')->count();
            $quoted = $group->filter(fn (GamePick $pick): bool => $pick->odds !== null && in_array($pick->result, ['won', 'lost', 'push', 'void'], true));
            $profit = $quoted->sum(fn (GamePick $pick): float => match ($pick->result) {
                'won' => $pick->odds - 1,
                'lost' => -1,
                default => 0,
            });
            $estimated = $group->filter(fn (GamePick $pick): bool => $pick->type === 'individual'
                && in_array($pick->result, ['won', 'lost'], true)
                && is_numeric(data_get($pick->legs, '0.estimate.conditional_win_probability')));
            $brier = $estimated->count() >= 20 ? $estimated->avg(fn (GamePick $pick): float => (data_get($pick->legs, '0.estimate.conditional_win_probability') - ($pick->result === 'won' ? 1 : 0)) ** 2) : null;

            return [
                'total' => $group->count(), 'won' => $won, 'lost' => $lost, 'push' => $group->where('result', 'push')->count(),
                'void' => $group->where('result', 'void')->count(), 'pending' => $group->whereIn('result', ['pending', 'unresolved'])->count(),
                'accuracy' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 1) : null,
                'quoted' => $quoted->count(), 'profit' => $quoted->isNotEmpty() ? round($profit, 2) : null,
                'roi' => $quoted->isNotEmpty() ? round($profit / $quoted->count() * 100, 1) : null,
                'calibration_count' => $estimated->count(), 'brier' => $brier !== null ? round($brier, 4) : null,
            ];
        };

        return [
            'all' => $summarize($picks),
            'markets' => $picks->groupBy('market')->map($summarize)->all(),
            'from' => $picks->min('gameAnalysis.generated_at')?->toIso8601String(),
            'to' => $picks->max('gameAnalysis.generated_at')?->toIso8601String(),
        ];
    }
}
