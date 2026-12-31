<?php

namespace App\Services;

class MarketRankingService
{
    public function withConsensus(array $quote, array $probabilities): array
    {
        if ($probabilities !== []) {
            sort($probabilities);
            $count = count($probabilities);
            $middle = intdiv($count, 2);
            $probability = $count % 2 ? $probabilities[$middle] : ($probabilities[$middle - 1] + $probabilities[$middle]) / 2;

            $quote['market_estimate'] = [
                'probability' => round($probability, 5),
                'expected_return' => round($probability * $quote['odds'] - 1, 5),
                'bookmakers' => $count,
            ];
        }

        return $quote;
    }

    public function ranking(array $quote): array
    {
        $market = $quote['market_estimate'] ?? null;
        if ($market !== null && is_numeric($market['probability'] ?? null)) {
            return [
                'method' => 'market',
                'probability' => $market['probability'],
                'expected_return' => $market['expected_return'] ?? null,
            ];
        }

        $estimate = $quote['estimate'] ?? null;
        if ($estimate !== null && is_numeric($estimate['conditional_win_probability'] ?? null)) {
            return [
                'method' => 'statistical',
                'probability' => $estimate['conditional_win_probability'],
                'expected_return' => $estimate['expected_return'],
            ];
        }

        return [
            'method' => 'implied',
            'probability' => 1 / $quote['odds'],
            'expected_return' => null,
        ];
    }

    public function ranked(array $quotes, int $limit): array
    {
        $quotes = collect($quotes)->filter(fn (array $quote): bool => is_numeric($quote['odds'] ?? null) && $quote['odds'] > 1);
        $moderate = $quotes->filter(fn (array $quote): bool => $quote['odds'] >= 1.4 && $quote['odds'] <= 3);
        if (($quotes->first()['market'] ?? null) !== 'moneyline' && $moderate->isNotEmpty()) {
            $quotes = $moderate;
        }

        return $quotes->map(fn (array $quote): array => [...$quote, 'ranking' => $this->ranking($quote)])
            ->sort(function (array $left, array $right): int {
                $leftRank = $left['ranking'];
                $rightRank = $right['ranking'];

                return ($rightRank['probability'] <=> $leftRank['probability'])
                    ?: ($rightRank['expected_return'] <=> $leftRank['expected_return']);
            })->take($limit)->values()->all();
    }

    public function gameShortlist(array $quotes, int $perMarket, array $recommended = []): array
    {
        $picks = collect($recommended)->where('type', 'individual')->keyBy('market');

        return collect($quotes)->groupBy('market')->flatMap(function ($group, string $market) use ($perMarket, $picks): array {
            $pick = $picks->get($market);
            $anchor = $pick
                ? $group->first(fn (array $quote): bool => $quote['selection'] === $pick['selection'] && ($quote['line'] ?? null) == ($pick['line'] ?? null))
                : null;
            $ranked = $this->ranked($group->all(), $group->count());
            $anchor ??= $ranked[0] ?? null;
            if ($anchor === null) {
                return [];
            }

            $anchor = [...$anchor, 'ranking' => $this->ranking($anchor), 'recommended' => $pick !== null && $anchor['selection'] === $pick['selection'] && ($anchor['line'] ?? null) == ($pick['line'] ?? null)];
            if ($market === 'moneyline' || $perMarket === 1) {
                return [$anchor];
            }

            $distance = $market === 'spread' ? 3 : 4;
            $alternatives = collect($ranked)->filter(fn (array $quote): bool => $quote['selection'] === $anchor['selection']
                && ($quote['line'] ?? null) != ($anchor['line'] ?? null)
                && abs((float) $quote['line'] - (float) $anchor['line']) <= $distance)
                ->unique('line')->take($perMarket - 1)->values()->all();

            return [$anchor, ...$alternatives];
        })->values()->all();
    }

    public function playerShortlist(array $quotes, int $perMarket, array $recommended = []): array
    {
        $ids = collect($recommended)->where('type', 'individual')->pluck('legs.0.id')->filter()->all();

        return collect($quotes)->groupBy('market')->flatMap(function ($group) use ($perMarket, $ids): array {
            $anchors = $group->filter(fn (array $quote): bool => in_array($quote['id'] ?? null, $ids, true))
                ->map(fn (array $quote): array => [...$quote, 'ranking' => $this->ranking($quote), 'recommended' => true]);

            return $anchors->concat($this->ranked($group->all(), $group->count()))->unique(function (array $quote): string {
                $selection = (string) $quote['selection'];
                $player = $quote['player_name'] ?? preg_replace('/\s*[-–]\s*(?:over|under|yes|no|más de|menos de)\b.*$/iu', '', $selection);

                return mb_strtolower(trim($player ?: $selection));
            })->take($perMarket)->values()->all();
        })->values()->all();
    }
}
