<?php

namespace App\Services;

use App\Models\GamePick;
use App\Models\NflGame;

class PickSettlementService
{
    public function __construct(private PortfolioBetSettlementService $portfolio, private NflPlayerMarketService $players, private PickPerformanceService $performance) {}

    public function settle(NflGame $game, bool $includeRetrospective = false, bool $correction = false): void
    {
        if (! $game->isFinal()) {
            return;
        }

        $home = data_get($game->scores, 'home.total');
        $away = data_get($game->scores, 'away.total');

        $settleableResults = $includeRetrospective ? ['pending', 'unresolved', 'retrospective'] : ['pending', 'unresolved'];
        GamePick::whereHas('gameAnalysis', fn ($query) => $query->where('nfl_game_id', $game->id))
            ->with('gameAnalysis:id,nfl_game_id,input_snapshot,generated_at')
            ->chunkById(100, function ($picks) use ($game, $home, $away, $correction, $includeRetrospective, $settleableResults): void {
                foreach ($picks as $pick) {
                    $reason = MatchSchedule::reviewReason($game, MatchSchedule::originalKickoff($pick->gameAnalysis));
                    if ($reason === null && ((! $correction && ! in_array($pick->result, $settleableResults, true))
                        || (! $includeRetrospective && $pick->gameAnalysis->generated_at->gte($game->kickoff_at)))) {
                        continue;
                    }
                    if ($reason !== null) {
                        $result = 'unresolved';
                    } elseif ($game->status === 'CANC') {
                        $result = 'void';
                    } elseif (! in_array($game->status, ['FT', 'AOT'], true) || ! is_numeric($home) || ! is_numeric($away)) {
                        $result = 'unresolved';
                    } elseif ($pick->type === 'parlay') {
                        $results = collect($pick->legs ?? [])->map(fn (array $leg): string => $this->outcome($leg, (int) $home, (int) $away, $game->detail ?? []));
                        $result = $results->contains('lost') ? 'lost' : match (true) {
                            $results->count() < 2 || $results->contains('unresolved') => 'unresolved',
                            $results->every(fn ($value): bool => $value === 'push') => 'push',
                            $results->every(fn ($value): bool => $value === 'won') => 'won',
                            default => 'unresolved',
                        };
                    } else {
                        $result = $this->outcome([...$pick->only(['market', 'selection', 'line']), ...($pick->legs[0] ?? [])], (int) $home, (int) $away, $game->detail ?? []);
                    }

                    if ($pick->result !== $result || ($result === 'unresolved') !== ($pick->settled_at === null)) {
                        $pick->update(['result' => $result, 'settled_at' => $result === 'unresolved' ? null : now()]);
                    }
                }
            });

        $this->portfolio->settleGame($game, $correction);
    }

    public function outcome(array $leg, int $home, int $away, array $detail): string
    {
        $side = $leg['selection'] ?? null;
        $line = $leg['line'] ?? null;
        $market = $leg['market'] ?? null;
        if ($market === 'moneyline' && in_array($side, ['home', 'away'], true)) {
            $margin = $side === 'home' ? $home - $away : $away - $home;
        } elseif ($market === 'spread' && in_array($side, ['home', 'away'], true) && is_numeric($line)) {
            $margin = ($side === 'home' ? $home - $away : $away - $home) + $line;
        } elseif ($market === 'total' && in_array($side, ['over', 'under'], true) && is_numeric($line)) {
            $margin = $side === 'over' ? $home + $away - $line : $line - $home - $away;
        } else {
            return $this->players->outcome($leg, $detail);
        }

        return $margin > 0 ? 'won' : ($margin < 0 ? 'lost' : 'push');
    }

    public function summary(): array
    {
        return $this->performance->summary('nfl');
    }
}
