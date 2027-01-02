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

    public function settle(FootballFixture $fixture, bool $includeRetrospective = false, bool $correction = false): void
    {
        if ($fixture->finalized_at === null || ! $fixture->isFinal()) {
            return;
        }
        $home = data_get($fixture->scores, 'home.total');
        $away = data_get($fixture->scores, 'away.total');
        $row = data_get($fixture->final_snapshot, 'fixture', []);
        $settleableResults = $includeRetrospective ? ['pending', 'unresolved', 'retrospective'] : ['pending', 'unresolved'];
        FootballPick::whereHas('footballAnalysis', fn ($query) => $query->where('football_fixture_id', $fixture->id))
            ->with('footballAnalysis:id,football_fixture_id,input_snapshot,generated_at')
            ->chunkById(100, function ($picks) use ($fixture, $home, $away, $row, $correction, $includeRetrospective, $settleableResults): void {
                foreach ($picks as $pick) {
                    $reason = MatchSchedule::reviewReason($fixture, MatchSchedule::originalKickoff($pick->footballAnalysis));
                    if ($reason === null && ((! $correction && ! in_array($pick->result, $settleableResults, true))
                        || (! $includeRetrospective && $pick->footballAnalysis->generated_at->gte($fixture->kickoff_at)))) {
                        continue;
                    }
                    if ($reason !== null) {
                        $result = 'unresolved';
                    } elseif ($fixture->status === 'CANC') {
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
                    if ($pick->result !== $result || ($result === 'unresolved') !== ($pick->settled_at === null)) {
                        $pick->update(['result' => $result, 'settled_at' => $result === 'unresolved' ? null : now()]);
                    }
                }
            });

        $this->portfolio->settleGame($fixture, $correction);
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
