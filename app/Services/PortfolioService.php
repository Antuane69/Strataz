<?php

namespace App\Services;

use App\Models\PersonalBet;
use Illuminate\Support\Collection;

class PortfolioService
{
    public function __construct(private OddsHistoryService $oddsHistory) {}

    public static function toCents(string|int|float $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    public static function grossReturnCents(int $stakeCents, string|int|float|null $odds): ?int
    {
        if ($odds === null || $stakeCents <= 0) {
            return null;
        }
        $hundredths = self::toCents($odds);
        if ($hundredths <= 100 || $stakeCents > intdiv(PHP_INT_MAX - 50, $hundredths)) {
            return null;
        }

        return intdiv($stakeCents * $hundredths + 50, 100);
    }

    /** @param Collection<int, PersonalBet> $bets */
    public function summary(Collection $bets): array
    {
        $settled = $bets->filter(fn (PersonalBet $bet): bool => $bet->netCents() !== null);
        $pending = $bets->where('status', 'pending');
        $staked = (int) $bets->sum('stake_cents');
        $settledStake = (int) $settled->sum('stake_cents');
        $recovered = (int) $settled->sum('return_cents');
        $net = $recovered - $settledStake;
        $won = $settled->where('status', 'won')->count();
        $lost = $settled->where('status', 'lost')->count();

        return [
            'count' => $bets->count(),
            'stake_cents' => $staked,
            'settled_stake_cents' => $settledStake,
            'recovered_cents' => $recovered,
            'net_cents' => $net,
            'pending_cents' => (int) $pending->sum('stake_cents'),
            'pending_count' => $pending->count(),
            'settled_count' => $settled->count(),
            'won' => $won,
            'lost' => $lost,
            'void' => $settled->where('status', 'void')->count(),
            'cashout' => $settled->where('status', 'cashout')->count(),
            'evaluated' => $won + $lost,
            'accuracy' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 2) : null,
            'roi' => $settledStake > 0 ? round($net / $settledStake * 100, 2) : null,
            'average_stake_cents' => $bets->isNotEmpty() ? (int) round($staked / $bets->count()) : null,
            'average_return_cents' => $settled->isNotEmpty() ? (int) round($recovered / $settled->count()) : null,
            ...$this->oddsHistory->summarize($bets->map(fn (PersonalBet $bet): ?array => $this->oddsHistory->personalComparison($bet))),
        ];
    }

    /** @param Collection<int, PersonalBet> $bets */
    public function breakdown(Collection $bets, string $field, array $labels): array
    {
        return $bets->groupBy($field)->map(fn (Collection $group, string $key): array => [
            'key' => $key,
            'label' => $labels[$key] ?? $key,
            ...$this->summary($group),
        ])->values()->all();
    }

    public function bet(PersonalBet $bet): array
    {
        $recommendation = $bet->recommendation_snapshot;

        return [
            'id' => $bet->id,
            'bet_date' => $bet->bet_date->toDateString(),
            'sport' => $bet->sport,
            'type' => $bet->type,
            'description' => $bet->description,
            'stake_cents' => $bet->stake_cents,
            'odds' => $bet->odds,
            'placed_bookmaker' => $bet->placed_bookmaker,
            'price_comparison' => $this->oddsHistory->personalComparison($bet),
            'return_cents' => $bet->return_cents,
            'status' => $bet->status,
            'settled_date' => $bet->settled_date?->toDateString(),
            'net_cents' => $bet->netCents(),
            'automatic_settled_at' => $bet->automatic_settled_at?->toIso8601String(),
            'automatic_result' => $bet->automatic_result,
            'linked_result' => $bet->nflPick?->result ?? $bet->footballPick?->result,
            'settlement_reason' => $bet->status === 'pending' ? MatchSchedule::recommendationReason($bet) : null,
            'custom_parlay' => $bet->custom_parlay_snapshot,
            'custom_parlay_results' => $bet->custom_parlay_results,
            'recommendation' => $recommendation === null ? null : [
                ...$recommendation,
                'match_url' => $bet->nfl_pick_id !== null || $bet->football_pick_id !== null
                    ? PortfolioRecommendationService::matchUrl($recommendation) : null,
            ],
        ];
    }
}
