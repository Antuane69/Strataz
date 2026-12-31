<?php

namespace App\Services;

use App\Models\NflGame;

class MarketEstimateService
{
    public function baseline(NflGame $game, array $recent): ?array
    {
        $game->loadMissing('homeTeam', 'awayTeam');
        $scores = [];
        foreach (['home' => $game->homeTeam->external_id, 'away' => $game->awayTeam->external_id] as $side => $team) {
            $rows = collect($recent[$side] ?? [])->filter(fn (array $row): bool => (int) $row['season'] === (int) $game->season
                && ($game->stage === 'Pre Season' || $row['stage'] !== 'Pre Season')
                && in_array($team, [$row['home_id'], $row['away_id']], true)
            )->unique('id')->take(5);

            if ($rows->count() < 5) {
                return null;
            }

            $scores[$side] = [
                'for' => $rows->map(fn (array $row): int => $row[$row['home_id'] === $team ? 'home_score' : 'away_score'])->all(),
                'against' => $rows->map(fn (array $row): int => $row[$row['home_id'] === $team ? 'away_score' : 'home_score'])->all(),
            ];
        }

        return $this->fromScores($scores['home']['for'], $scores['home']['against'], $scores['away']['for'], $scores['away']['against']);
    }

    public function fromScores(array $homeFor, array $homeAgainst, array $awayFor, array $awayAgainst): ?array
    {
        $homeMean = (array_sum($homeFor) + array_sum($awayAgainst)) / 10;
        $awayMean = (array_sum($awayFor) + array_sum($homeAgainst)) / 10;
        $variance = ($this->variance($homeFor) + $this->variance($awayAgainst)
            + $this->variance($awayFor) + $this->variance($homeAgainst)) / 2;

        if ($variance < 1) {
            return null;
        }

        return [
            'version' => 'points-normal-v1', 'home_mean' => $homeMean, 'away_mean' => $awayMean,
            'deviation' => sqrt($variance), 'sample_home' => 5, 'sample_away' => 5,
        ];
    }

    public function estimate(array $quote, ?array $baseline): ?array
    {
        if ($baseline === null) {
            return null;
        }

        $line = $quote['line'] ?? 0;
        $side = $quote['selection'];
        $margin = $baseline['home_mean'] - $baseline['away_mean'];
        $total = $baseline['home_mean'] + $baseline['away_mean'];

        if (in_array($quote['market'], ['moneyline', 'spread'], true)) {
            $mean = $side === 'home' ? $margin : -$margin;
            $threshold = -$line;
            $deviation = $baseline['margin_deviation'] ?? $baseline['deviation'];
        } elseif ($quote['market'] === 'total') {
            $mean = $side === 'over' ? $total : -$total;
            $threshold = $side === 'over' ? $line : -$line;
            $deviation = $baseline['total_deviation'] ?? $baseline['deviation'];
        } else {
            return null;
        }

        $integer = abs($threshold - round($threshold)) < 0.00001;
        $lower = $integer ? $threshold - 0.5 : floor($threshold) + 0.5;
        $upper = $integer ? $threshold + 0.5 : $lower;
        $loss = $this->cdf(($lower - $mean) / $deviation);
        $win = 1 - $this->cdf(($upper - $mean) / $deviation);
        $push = max(0, 1 - $loss - $win);
        $conditionalWin = $win + $loss > 0 ? $win / ($win + $loss) : null;
        $calibration = $baseline['calibrators'][$quote['market']] ?? null;
        if ($conditionalWin !== null && $calibration !== null) {
            $reverse = in_array($side, ['away', 'under'], true);
            $calibrated = app(ProbabilityCalibration::class)->apply($reverse ? 1 - $conditionalWin : $conditionalWin, $calibration);
            $conditionalWin = $reverse ? 1 - $calibrated : $calibrated;
            $win = (1 - $push) * $conditionalWin;
            $loss = (1 - $push) * (1 - $conditionalWin);
        }

        return [
            'version' => $baseline['version'], 'sample_home' => $baseline['sample_home'], 'sample_away' => $baseline['sample_away'],
            'win_probability' => round($win, 5), 'push_probability' => round($push, 5),
            'conditional_win_probability' => $conditionalWin !== null ? round($conditionalWin, 5) : null,
            'expected_return' => round($win * ($quote['odds'] - 1) - $loss, 5),
            'calibrated' => $calibration !== null,
        ];
    }

    private function variance(array $values): float
    {
        $average = array_sum($values) / count($values);

        return array_sum(array_map(fn (int $value): float => ($value - $average) ** 2, $values)) / (count($values) - 1);
    }

    /** Standard normal CDF approximation, using the score margin or total as a continuous distribution with continuity correction. */
    private function cdf(float $z): float
    {
        $absolute = abs($z);
        $t = 1 / (1 + 0.2316419 * $absolute);
        $density = exp(-$absolute ** 2 / 2) / sqrt(2 * M_PI);
        $tail = $density * ($t * 0.319381530 - $t ** 2 * 0.356563782 + $t ** 3 * 1.781477937 - $t ** 4 * 1.821255978 + $t ** 5 * 1.330274429);

        return $z >= 0 ? 1 - $tail : $tail;
    }
}
