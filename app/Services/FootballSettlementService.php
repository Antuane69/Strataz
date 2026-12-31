<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\FootballPick;

class FootballSettlementService
{
    public function __construct(private FootballMarketService $markets, private PortfolioBetSettlementService $portfolio, private PickPerformanceService $performance) {}

    public function outcome(array $leg, int $home, int $away, array $row = []): string
    {
        return $this->markets->outcome($leg, $home, $away, $row);
    }

    public function settle(FootballFixture $fixture, bool $includeRetrospective = false): void
    {
        if ($fixture->finalized_at === null || ! $fixture->isFinal()) {
            return;
        }
        $home = data_get($fixture->scores, 'home.total');
        $away = data_get($fixture->scores, 'away.total');
        $row = data_get($fixture->final_snapshot, 'fixture', []);
        $settleableResults = $includeRetrospective ? ['pending', 'unresolved', 'retrospective'] : ['pending', 'unresolved'];
        FootballPick::whereIn('result', $settleableResults)
            ->whereHas('footballAnalysis', fn ($query) => $query->where('football_fixture_id', $fixture->id)
                ->when(! $includeRetrospective, fn ($analysis) => $analysis->where('generated_at', '<', $fixture->kickoff_at)))
            ->chunkById(100, function ($picks) use ($fixture, $home, $away, $row): void {
                foreach ($picks as $pick) {
                    if ($fixture->status === 'CANC') {
                        $result = 'void';
                    } elseif (! is_numeric($home) || ! is_numeric($away)) {
                        continue;
                    } elseif ($pick->type === 'parlay') {
                        $results = collect($pick->legs ?? [])->map(fn (array $leg): string => $this->outcome($leg, (int) $home, (int) $away, $row));
                        $result = match (true) {
                            $results->count() < 2 => 'unresolved',
                            $results->contains('lost') => 'lost',
                            $results->every(fn ($value) => $value === 'won') => 'won',
                            $results->every(fn ($value) => $value === 'push') => 'push',
                            $results->every(fn ($value) => $value === 'void') => 'void',
                            default => 'unresolved',
                        };
                    } else {
                        $leg = [...$pick->only(['market', 'selection', 'line']), ...($pick->legs[0] ?? [])];
                        $result = $this->outcome($leg, (int) $home, (int) $away, $row);
                    }
                    $pick->update(['result' => $result, 'settled_at' => $result === 'unresolved' ? null : now()]);
                }
            });

        $this->portfolio->settleGame($fixture);
    }

    public function compatible(array $legs): bool
    {
        return $this->markets->compatible($legs);
    }

    public function summary(): array
    {
        return $this->performance->summary('football');
    }
}
