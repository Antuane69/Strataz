<?php

namespace App\Services;

use App\Models\FootballFixture;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FootballGoalModel
{
    public const VERSION = 'football-poisson-v1';

    public const PRIOR_GAMES = 10;

    public const MINIMUM_LEAGUE_MATCHES = 100;

    private const TOTAL_LINES = ['1.5', '2.5', '3.5'];

    /** @return array<int, array{id: int, season: int, home: int, away: int, kickoff: int, available: int, home_goals: int, away_goals: int}> */
    public function history(): array
    {
        $history = [];
        foreach (DB::table('football_goal_results')->get() as $row) {
            $kickoff = CarbonImmutable::parse($row->kickoff_at, 'UTC');
            $history[$row->external_id] = [
                'id' => (int) $row->external_id, 'season' => (int) $row->season,
                'home' => (int) $row->home_team_external_id, 'away' => (int) $row->away_team_external_id,
                'kickoff' => $kickoff->timestamp, 'available' => $kickoff->startOfDay()->addDay()->timestamp,
                'home_goals' => (int) $row->home_goals, 'away_goals' => (int) $row->away_goals,
            ];
        }
        $fixtures = FootballFixture::with(['homeTeam:id,external_id', 'awayTeam:id,external_id'])
            ->where('league_id', config('pixelstats.football.league'))->where('status', 'FT')
            ->whereNotNull('finalized_at')->whereNotNull('final_snapshot')->get();
        foreach ($fixtures as $fixture) {
            $home = data_get($fixture->final_snapshot, 'fixture.score.fulltime.home');
            $away = data_get($fixture->final_snapshot, 'fixture.score.fulltime.away');
            if (! is_int($home) || ! is_int($away) || $home < 0 || $away < 0
                || data_get($fixture->final_snapshot, 'fixture.fixture.status.short') !== 'FT'
                || $home != data_get($fixture->scores, 'home.total') || $away != data_get($fixture->scores, 'away.total')) {
                continue;
            }
            $history[$fixture->external_id] = [
                'id' => (int) $fixture->external_id, 'season' => (int) $fixture->season,
                'home' => (int) $fixture->homeTeam->external_id, 'away' => (int) $fixture->awayTeam->external_id,
                'kickoff' => $fixture->kickoff_at->timestamp,
                'available' => $fixture->finalized_at->timestamp,
                'home_goals' => $home, 'away_goals' => $away,
            ];
        }

        return array_values($history);
    }

    public function predict(FootballFixture $fixture, CarbonImmutable $cutoff): ?array
    {
        $fixture->loadMissing('homeTeam', 'awayTeam');

        return $this->estimate(
            $this->history(), $fixture->homeTeam->external_id, $fixture->awayTeam->external_id,
            min($cutoff->timestamp, $fixture->kickoff_at->timestamp), self::PRIOR_GAMES, $fixture->external_id,
        );
    }

    /** @param array<int, array{id: int, season: int, home: int, away: int, kickoff: int, available: int, home_goals: int, away_goals: int}> $history */
    public function estimate(array $history, int $homeTeam, int $awayTeam, int $cutoff, int $priorGames, ?int $excludeId = null): ?array
    {
        $start = CarbonImmutable::createFromTimestampUTC($cutoff)->subYears(3)->timestamp;
        $league = ['count' => 0, 'weight' => 0.0, 'home_goals' => 0.0, 'away_goals' => 0.0];
        $home = ['count' => 0, 'weight' => 0.0, 'for' => 0.0, 'against' => 0.0];
        $away = $home;
        $last = null;
        foreach ($history as $row) {
            if ($row['id'] === $excludeId || $row['kickoff'] < $start || $row['kickoff'] >= $cutoff || $row['available'] >= $cutoff) {
                continue;
            }
            $weight = 0.5 ** (($cutoff - $row['kickoff']) / (365 * 86400));
            $league['count']++;
            $league['weight'] += $weight;
            $league['home_goals'] += $weight * $row['home_goals'];
            $league['away_goals'] += $weight * $row['away_goals'];
            $last = max($last ?? 0, $row['kickoff']);
            if ($row['home'] === $homeTeam) {
                $home['count']++;
                $home['weight'] += $weight;
                $home['for'] += $weight * $row['home_goals'];
                $home['against'] += $weight * $row['away_goals'];
            }
            if ($row['away'] === $awayTeam) {
                $away['count']++;
                $away['weight'] += $weight;
                $away['for'] += $weight * $row['away_goals'];
                $away['against'] += $weight * $row['home_goals'];
            }
        }
        if ($league['count'] < self::MINIMUM_LEAGUE_MATCHES || $league['weight'] <= 0) {
            return null;
        }
        $leagueHome = max(0.05, $league['home_goals'] / $league['weight']);
        $leagueAway = max(0.05, $league['away_goals'] / $league['weight']);
        $homeAttack = ($home['for'] + $priorGames * $leagueHome) / ($home['weight'] + $priorGames);
        $homeDefense = ($home['against'] + $priorGames * $leagueAway) / ($home['weight'] + $priorGames);
        $awayAttack = ($away['for'] + $priorGames * $leagueAway) / ($away['weight'] + $priorGames);
        $awayDefense = ($away['against'] + $priorGames * $leagueHome) / ($away['weight'] + $priorGames);
        $homeGoals = min(6, max(0.05, $homeAttack * $awayDefense / $leagueHome));
        $awayGoals = min(6, max(0.05, $awayAttack * $homeDefense / $leagueAway));

        return [
            'version' => self::VERSION, 'as_of' => CarbonImmutable::createFromTimestampUTC($cutoff)->toIso8601String(),
            'latest_result_at' => CarbonImmutable::createFromTimestampUTC($last)->toIso8601String(),
            'sample_league' => $league['count'], 'sample_home' => $home['count'], 'sample_away' => $away['count'],
            'effective_home' => round($home['weight'], 2), 'effective_away' => round($away['weight'], 2), 'prior_games' => $priorGames,
            'league_home_goals' => $leagueHome, 'league_away_goals' => $leagueAway,
            'expected_home_goals' => $homeGoals, 'expected_away_goals' => $awayGoals,
            'probabilities' => $this->probabilities($homeGoals, $awayGoals),
        ];
    }

    public function probabilities(float $homeGoals, float $awayGoals): array
    {
        $home = $this->distribution($homeGoals);
        $away = $this->distribution($awayGoals);
        $result = ['home' => 0.0, 'draw' => 0.0, 'away' => 0.0];
        foreach ($home as $h => $homeProbability) {
            foreach ($away as $a => $awayProbability) {
                $result[$h > $a ? 'home' : ($h === $a ? 'draw' : 'away')] += $homeProbability * $awayProbability;
            }
        }
        $total = [];
        $mean = $homeGoals + $awayGoals;
        foreach (self::TOTAL_LINES as $line) {
            $term = exp(-$mean);
            $under = $term;
            for ($goals = 1; $goals <= floor((float) $line); $goals++) {
                $term *= $mean / $goals;
                $under += $term;
            }
            $total[$line] = ['over' => 1 - $under, 'under' => $under];
        }
        $both = (1 - exp(-$homeGoals)) * (1 - exp(-$awayGoals));

        return ['result_1x2' => $result, 'goals_total' => $total, 'both_score' => ['yes' => $both, 'no' => 1 - $both]];
    }

    public function distribution(float $mean, int $limit = 35): array
    {
        $probabilities = [exp(-$mean)];
        for ($goals = 1; $goals <= $limit; $goals++) {
            $probabilities[$goals] = $probabilities[$goals - 1] * $mean / $goals;
        }
        $mass = array_sum($probabilities);

        return array_map(fn (float $probability): float => $probability / $mass, $probabilities);
    }

    public function quoteEstimate(array $quote, ?array $model, bool $expandTotals = false): ?array
    {
        if ($model === null || ! is_numeric($quote['odds'] ?? null) || $quote['odds'] <= 1) {
            return null;
        }
        $market = $quote['market'] ?? null;
        $selection = $quote['selection'] ?? null;
        $probability = match ($market) {
            'result_1x2' => $model['probabilities']['result_1x2'][$selection] ?? null,
            'both_score' => $model['probabilities']['both_score'][$selection] ?? null,
            'goals_total' => $model['probabilities']['goals_total'][(string) ($quote['line'] ?? '')][$selection] ?? null,
            default => null,
        };
        $push = 0.0;
        if ($expandTotals && $probability === null && $market === 'goals_total' && in_array($selection, ['over', 'under'], true) && is_numeric($quote['line'] ?? null)
            && is_numeric($model['expected_home_goals'] ?? null) && is_numeric($model['expected_away_goals'] ?? null)) {
            $line = (float) $quote['line'];
            $probability = 0.0;
            foreach ($this->distribution($model['expected_home_goals'] + $model['expected_away_goals'], 70) as $goals => $mass) {
                if ($goals == $line) {
                    $push += $mass;
                } elseif ($selection === 'over' ? $goals > $line : $goals < $line) {
                    $probability += $mass;
                }
            }
        }
        if ($probability === null) {
            return null;
        }

        return [
            'version' => self::VERSION, 'sample_home' => $model['sample_home'], 'sample_away' => $model['sample_away'],
            'win_probability' => $probability, 'push_probability' => $push,
            'conditional_win_probability' => $push < 1 ? $probability / (1 - $push) : null,
            'expected_return' => $probability * (float) $quote['odds'] + $push - 1,
        ];
    }
}
