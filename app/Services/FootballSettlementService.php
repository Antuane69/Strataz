<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\FootballPick;

class FootballSettlementService
{
    public function outcome(array $leg, int $home, int $away): string
    {
        $selection = $leg['selection'] ?? null;

        return match ($leg['market'] ?? null) {
            'result_1x2' => in_array($selection, ['home', 'draw', 'away'], true)
                ? ($selection === ($home > $away ? 'home' : ($home < $away ? 'away' : 'draw')) ? 'won' : 'lost') : 'unresolved',
            'goals_total' => is_numeric($leg['line'] ?? null) && in_array($selection, ['over', 'under'], true)
                ? ($home + $away == $leg['line'] ? 'push' : (($selection === 'over' ? $home + $away > $leg['line'] : $home + $away < $leg['line']) ? 'won' : 'lost')) : 'unresolved',
            'both_score' => in_array($selection, ['yes', 'no'], true)
                ? (($selection === 'yes') === ($home > 0 && $away > 0) ? 'won' : 'lost') : 'unresolved',
            default => 'unresolved',
        };
    }

    public function settle(FootballFixture $fixture, bool $includeRetrospective = false): void
    {
        if ($fixture->finalized_at === null || ! $fixture->isFinal()) {
            return;
        }
        $home = data_get($fixture->scores, 'home.total');
        $away = data_get($fixture->scores, 'away.total');
        $settleableResults = $includeRetrospective ? ['pending', 'unresolved', 'retrospective'] : ['pending', 'unresolved'];
        FootballPick::whereIn('result', $settleableResults)
            ->whereHas('footballAnalysis', fn ($query) => $query->where('football_fixture_id', $fixture->id)
                ->when(! $includeRetrospective, fn ($analysis) => $analysis->where('generated_at', '<', $fixture->kickoff_at)))
            ->chunkById(100, function ($picks) use ($fixture, $home, $away): void {
                foreach ($picks as $pick) {
                    if ($fixture->status === 'CANC') {
                        $result = 'void';
                    } elseif (! is_numeric($home) || ! is_numeric($away)) {
                        continue;
                    } elseif ($pick->type === 'parlay') {
                        $results = collect($pick->legs ?? [])->map(fn (array $leg): string => $this->outcome($leg, (int) $home, (int) $away));
                        $result = $results->count() < 2 ? 'unresolved' : ($results->contains('lost') ? 'lost' : ($results->every(fn ($value) => $value === 'won') ? 'won' : 'unresolved'));
                    } else {
                        $result = $this->outcome($pick->only(['market', 'selection', 'line']), (int) $home, (int) $away);
                    }
                    $pick->update(['result' => $result, 'settled_at' => $result === 'unresolved' ? null : now()]);
                }
            });
    }

    public function compatible(array $legs): bool
    {
        for ($home = 0; $home <= 8; $home++) {
            for ($away = 0; $away <= 8; $away++) {
                if (collect($legs)->every(fn (array $leg): bool => $this->outcome($leg, $home, $away) === 'won')) {
                    return true;
                }
            }
        }

        return false;
    }

    public function summary(): array
    {
        $picks = FootballPick::with(['footballAnalysis:id,football_fixture_id,generated_at', 'footballAnalysis.footballFixture:id,kickoff_at'])
            ->orderBy('id')->get()->unique(fn (FootballPick $pick): string => $pick->footballAnalysis->football_fixture_id.'|'.$pick->fingerprint);
        $isRetrospective = fn (FootballPick $pick): bool => $pick->result === 'retrospective'
            || $pick->footballAnalysis->generated_at->gte($pick->footballAnalysis->footballFixture->kickoff_at);

        $summarize = function ($group) use ($isRetrospective): array {
            $won = $group->where('result', 'won')->count();
            $lost = $group->where('result', 'lost')->count();
            $retrospective = $group->filter($isRetrospective)->count();
            $quoted = $group->filter(fn (FootballPick $pick): bool => $pick->odds !== null && in_array($pick->result, ['won', 'lost', 'push', 'void'], true));
            $profit = $quoted->sum(fn (FootballPick $pick): float => match ($pick->result) {
                'won' => $pick->odds - 1, 'lost' => -1, default => 0,
            });
            $estimated = $group->filter(fn (FootballPick $pick): bool => $pick->type === 'individual'
                && ! $isRetrospective($pick)
                && in_array($pick->result, ['won', 'lost'], true)
                && data_get($pick->legs, '0.estimate.version') === FootballGoalModel::VERSION
                && is_numeric(data_get($pick->legs, '0.estimate.conditional_win_probability')));
            $brier = $estimated->count() >= 20 ? $estimated->avg(fn (FootballPick $pick): float => (data_get($pick->legs, '0.estimate.conditional_win_probability') - ($pick->result === 'won' ? 1 : 0)) ** 2) : null;

            return [
                'total' => $group->count(), 'won' => $won, 'lost' => $lost, 'push' => $group->where('result', 'push')->count(), 'void' => $group->where('result', 'void')->count(),
                'pending' => $group->whereIn('result', ['pending', 'unresolved', 'retrospective'])->count(), 'accuracy' => $won + $lost ? round($won / ($won + $lost) * 100, 1) : null,
                'pregame' => $group->count() - $retrospective, 'retrospective' => $retrospective,
                'quoted' => $quoted->count(), 'profit' => $quoted->isNotEmpty() ? round($profit, 2) : null, 'roi' => $quoted->isNotEmpty() ? round($profit / $quoted->count() * 100, 1) : null,
                'calibration_count' => $estimated->count(), 'brier' => $brier !== null ? round($brier, 4) : null,
            ];
        };

        return ['all' => $summarize($picks), 'markets' => $picks->groupBy('market')->map($summarize)->all(),
            'from' => $picks->min('footballAnalysis.generated_at')?->toIso8601String(), 'to' => $picks->max('footballAnalysis.generated_at')?->toIso8601String()];
    }
}
