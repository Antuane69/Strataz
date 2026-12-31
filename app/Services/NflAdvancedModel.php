<?php

namespace App\Services;

use App\Models\NflGame;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NflAdvancedModel
{
    public const VERSION = 'nfl-ridge-v2';

    public const PLAYER_VERSION = 'nfl-player-empirical-v1';

    public const RIDGE = 30.0;

    public const ADVANCED_WEIGHT = 1.0;

    private const PLAYER_CALIBRATION = [
        'Yardas terrestres' => ['intercept' => -0.235575, 'slope' => 0.876631, 'sample' => 4803],
        'Touchdowns por jugadores' => ['intercept' => -0.493592, 'slope' => 0.941146, 'sample' => 2502],
        'Yardas de recepción' => ['intercept' => -0.20955, 'slope' => 0.699447, 'sample' => 9072],
        'Yardas terrestres + yardas de recepción' => ['intercept' => -0.171137, 'slope' => 0.776176, 'sample' => 11340],
        'Recepciones' => ['intercept' => -0.120925, 'slope' => 0.946864, 'sample' => 8007],
        'Acarreos' => ['intercept' => -0.087058, 'slope' => 0.993456, 'sample' => 4193],
        'Player Passing Yards' => ['intercept' => 0.037642, 'slope' => 1.164084, 'sample' => 1350],
        'Player Passing Completions' => ['intercept' => 0.037453, 'slope' => 1.22215, 'sample' => 1353],
        'Player Passing Touchdowns' => ['intercept' => -0.09358, 'slope' => 1.036151, 'sample' => 797],
        'Player Interceptions' => ['intercept' => -0.249931, 'slope' => 0.89356, 'sample' => 593],
    ];

    private const MINIMUM_TEAM_GAMES = 5;

    private const MINIMUM_LEAGUE_GAMES = 80;

    private const TARGETS = ['points', 'passing_yards', 'rushing_yards', 'touchdowns'];

    private const TEAMS = [
        'ARI' => 'Arizona Cardinals', 'ATL' => 'Atlanta Falcons', 'BAL' => 'Baltimore Ravens',
        'BUF' => 'Buffalo Bills', 'CAR' => 'Carolina Panthers', 'CHI' => 'Chicago Bears',
        'CIN' => 'Cincinnati Bengals', 'CLE' => 'Cleveland Browns', 'DAL' => 'Dallas Cowboys',
        'DEN' => 'Denver Broncos', 'DET' => 'Detroit Lions', 'GB' => 'Green Bay Packers',
        'HOU' => 'Houston Texans', 'IND' => 'Indianapolis Colts', 'JAX' => 'Jacksonville Jaguars',
        'KC' => 'Kansas City Chiefs', 'LV' => 'Las Vegas Raiders', 'LAC' => 'Los Angeles Chargers',
        'LA' => 'Los Angeles Rams', 'MIA' => 'Miami Dolphins', 'MIN' => 'Minnesota Vikings',
        'NE' => 'New England Patriots', 'NO' => 'New Orleans Saints', 'NYG' => 'New York Giants',
        'NYJ' => 'New York Jets', 'PHI' => 'Philadelphia Eagles', 'PIT' => 'Pittsburgh Steelers',
        'SEA' => 'Seattle Seahawks', 'SF' => 'San Francisco 49ers', 'TB' => 'Tampa Bay Buccaneers',
        'TEN' => 'Tennessee Titans', 'WAS' => 'Washington Commanders',
    ];

    public static function teamCode(string $team): ?string
    {
        $aliases = ['LAR' => 'LA', 'JAC' => 'JAX', 'OAK' => 'LV', 'SD' => 'LAC', 'WSH' => 'WAS', 'Washington Football Team' => 'WAS', 'Washington Redskins' => 'WAS', 'Oakland Raiders' => 'LV', 'St. Louis Rams' => 'LA'];
        if (isset($aliases[$team])) {
            return $aliases[$team];
        }
        if (isset(self::TEAMS[$team])) {
            return $team;
        }

        return array_search($team, self::TEAMS, true) ?: null;
    }

    public static function playerKey(string $name): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', Str::ascii($name)) ?? '');
    }

    public function history(?int $cutoff = null): array
    {
        $query = DB::table('nfl_model_games')->whereNotNull('home_points')->whereNotNull('away_points')->whereNotNull('home_stats')->whereNotNull('away_stats');
        if ($cutoff !== null) {
            $query->where('kickoff_at', '<=', CarbonImmutable::createFromTimestampUTC($cutoff)->subHours(8)->toDateTimeString());
        }

        return $query->orderBy('kickoff_at')->orderBy('game_id')->get()->map(fn ($row): array => [
            'id' => $row->game_id, 'season' => (int) $row->season,
            'kickoff' => CarbonImmutable::parse($row->kickoff_at, 'UTC')->timestamp,
            'home' => $row->home_team, 'away' => $row->away_team, 'neutral' => (bool) $row->neutral_site,
            'home_result' => ['points' => (int) $row->home_points, ...json_decode($row->home_stats, true)],
            'away_result' => ['points' => (int) $row->away_points, ...json_decode($row->away_stats, true)],
            'roof' => $row->roof, 'temperature_c' => $row->temperature_c, 'wind_kmh' => $row->wind_kmh,
            'spread_line' => $row->spread_line, 'total_line' => $row->total_line,
        ])->all();
    }

    public function examples(array $history): array
    {
        $state = $this->emptyState();
        $cursor = 0;
        $examples = [];
        foreach ($history as $game) {
            while ($cursor < count($history) && $history[$cursor]['kickoff'] + 8 * 3600 <= $game['kickoff']) {
                $this->observe($state, $history[$cursor++]);
            }
            $inputs = $this->inputs($state, $game);
            if ($inputs !== null) {
                $examples[] = [...$game, ...$inputs];
            }
        }

        return $examples;
    }

    private function emptyState(): array
    {
        return ['count' => 0, 'teams' => [], 'ratings' => [], 'league' => ['points' => 0.0, 'passing_yards' => 0.0, 'rushing_yards' => 0.0, 'touchdowns' => 0.0, 'epa_per_play' => 0.0]];
    }

    private function observe(array &$state, array $game): void
    {
        $homeRating = $this->rating($state, $game['home'], $game['season']);
        $awayRating = $this->rating($state, $game['away'], $game['season']);
        $expected = 1 / (1 + 10 ** (($awayRating - $homeRating - ($game['neutral'] ? 0 : 35)) / 400));
        $actual = $game['home_result']['points'] <=> $game['away_result']['points'];
        $change = 24 * (($actual + 1) / 2 - $expected);
        $state['ratings'][$game['home']] = ['value' => $homeRating + $change, 'season' => $game['season']];
        $state['ratings'][$game['away']] = ['value' => $awayRating - $change, 'season' => $game['season']];

        foreach (['home', 'away'] as $side) {
            $other = $side === 'home' ? 'away' : 'home';
            $team = $game[$side];
            $result = $game[$side.'_result'];
            $state['teams'][$team][] = [
                'kickoff' => $game['kickoff'], 'season' => $game['season'],
                'home' => $game['neutral'] ? null : $side === 'home',
                'own' => $result, 'opponent' => $game[$other.'_result'],
            ];
            $state['teams'][$team] = array_slice($state['teams'][$team], -20);
            foreach ($state['league'] as $metric => &$sum) {
                $sum += $result[$metric];
            }
            unset($sum);
        }
        $state['count']++;
    }

    private function rating(array $state, string $team, int $season): float
    {
        $rating = $state['ratings'][$team] ?? ['value' => 1500, 'season' => $season];

        return 1500 + ($rating['value'] - 1500) * 0.7 ** max(0, $season - $rating['season']);
    }

    private function profile(array $rows, array $league, bool $home, int $kickoff): array
    {
        $sum = ['own' => array_fill_keys(array_keys($league), 0.0), 'opponent' => array_fill_keys(array_keys($league), 0.0)];
        $weight = 0.0;
        $venueWeight = 0.0;
        $venuePoints = 0.0;
        foreach (array_reverse($rows) as $index => $row) {
            $w = 0.5 ** (($kickoff - $row['kickoff']) / (180 * 86400)) * 0.94 ** $index;
            foreach ($sum as $side => &$values) {
                foreach ($values as $metric => &$value) {
                    $value += $w * $row[$side][$metric];
                }
                unset($value);
            }
            unset($values);
            $weight += $w;
            if ($row['home'] === $home) {
                $venueWeight += $w;
                $venuePoints += $w * $row['own']['points'];
            }
        }
        foreach ($sum as &$metrics) {
            foreach ($metrics as $metric => &$value) {
                $value = ($value + 4 * $league[$metric]) / ($weight + 4);
            }
            unset($value);
        }
        unset($metrics);
        $last = $rows[array_key_last($rows)]['kickoff'];
        $days = ($kickoff - $last) / 86400;

        return [
            ...$sum, 'venue_points' => ($venuePoints + 4 * $sum['own']['points']) / ($venueWeight + 4),
            'rest' => $days > 30 ? 7.0 : min(14, max(3, $days)), 'count' => count($rows),
        ];
    }

    private function inputs(array $state, array $game): ?array
    {
        $homeRows = $state['teams'][$game['home']] ?? [];
        $awayRows = $state['teams'][$game['away']] ?? [];
        if ($state['count'] < self::MINIMUM_LEAGUE_GAMES || count($homeRows) < self::MINIMUM_TEAM_GAMES || count($awayRows) < self::MINIMUM_TEAM_GAMES) {
            return null;
        }
        $league = array_map(fn (float $value): float => $value / (2 * $state['count']), $state['league']);
        $home = $this->profile($homeRows, $league, true, $game['kickoff']);
        $away = $this->profile($awayRows, $league, false, $game['kickoff']);
        $ratingDiff = ($this->rating($state, $game['home'], $game['season']) - $this->rating($state, $game['away'], $game['season'])) / 150;
        $weather = $this->weatherFeatures($game['roof'] ?? null, $game['temperature_c'] ?? null, $game['wind_kmh'] ?? null);

        return [
            'home_features' => $this->features($home, $away, $league, $game['neutral'] ? 0 : 1, $ratingDiff, $weather),
            'away_features' => $this->features($away, $home, $league, $game['neutral'] ? 0 : -1, -$ratingDiff, $weather),
            'sample_home' => $home['count'], 'sample_away' => $away['count'], 'sample_league' => $state['count'],
            'league' => $league, 'home_profile' => $home, 'away_profile' => $away,
            'legacy' => $this->legacy($homeRows, $awayRows, $game['season']),
            'weather_applied' => $weather['applied'],
        ];
    }

    private function weatherFeatures(?string $roof, ?float $temperature, ?float $wind): array
    {
        $open = in_array($roof, ['outdoors', 'open', 'outdoor', 'covered_open_sides'], true);

        return [
            'wind' => $open && $wind !== null ? max(0, $wind - 10) / 20 : 0.0,
            'cold' => $open && $temperature !== null ? max(0, 5 - $temperature) / 15 : 0.0,
            'applied' => $open && ($wind !== null || $temperature !== null),
        ];
    }

    private function features(array $own, array $opponent, array $league, int $venue, float $ratingDiff, array $weather): array
    {
        return [
            1.0, (float) $venue,
            ($own['own']['points'] - $league['points']) / 7,
            ($opponent['opponent']['points'] - $league['points']) / 7,
            ($own['own']['epa_per_play'] - $league['epa_per_play']) * 5,
            ($opponent['opponent']['epa_per_play'] - $league['epa_per_play']) * 5,
            $ratingDiff, ($own['rest'] - $opponent['rest']) / 7,
            $venue === 0 ? 0.0 : ($own['venue_points'] - $own['own']['points']) / 7,
            ($own['own']['passing_yards'] - $league['passing_yards']) / 50,
            ($opponent['opponent']['passing_yards'] - $league['passing_yards']) / 50,
            ($own['own']['rushing_yards'] - $league['rushing_yards']) / 30,
            ($opponent['opponent']['rushing_yards'] - $league['rushing_yards']) / 30,
            $weather['wind'], $weather['cold'],
        ];
    }

    private function legacy(array $home, array $away, int $season): ?array
    {
        $home = array_slice(array_values(array_filter($home, fn (array $row): bool => $row['season'] === $season)), -5);
        $away = array_slice(array_values(array_filter($away, fn (array $row): bool => $row['season'] === $season)), -5);
        if (count($home) < 5 || count($away) < 5) {
            return null;
        }

        return app(MarketEstimateService::class)->fromScores(
            array_column(array_column($home, 'own'), 'points'), array_column(array_column($home, 'opponent'), 'points'),
            array_column(array_column($away, 'own'), 'points'), array_column(array_column($away, 'opponent'), 'points'),
        );
    }

    public function fit(array $examples, float $ridge = self::RIDGE): ?array
    {
        if (count($examples) < 120) {
            return null;
        }
        $size = count($examples[0]['home_features']);
        $matrix = array_fill(0, $size, array_fill(0, $size, 0.0));
        $targets = array_fill_keys(self::TARGETS, array_fill(0, $size, 0.0));
        foreach ($examples as $game) {
            foreach (['home', 'away'] as $side) {
                $features = $game[$side.'_features'];
                $result = $game[$side.'_result'];
                foreach ($features as $i => $x) {
                    foreach ($features as $j => $y) {
                        $matrix[$i][$j] += $x * $y;
                    }
                    foreach (self::TARGETS as $target) {
                        $targets[$target][$i] += $x * $result[$target];
                    }
                }
            }
        }
        for ($i = 1; $i < $size; $i++) {
            $matrix[$i][$i] += $ridge;
        }
        $coefficients = [];
        foreach ($targets as $metric => $values) {
            $coefficients[$metric] = $this->solve($matrix, $values);
        }
        $fit = ['coefficients' => $coefficients, 'training_games' => count($examples), 'ridge' => $ridge, 'advanced_weight' => 1.0];

        return [...$fit, ...$this->residuals($fit, $examples)];
    }

    public function blend(array $fit, float $weight, array $training): array
    {
        $fit['advanced_weight'] = $weight;

        return [...$fit, ...$this->residuals($fit, $training)];
    }

    private function solve(array $matrix, array $values): array
    {
        $size = count($values);
        for ($i = 0; $i < $size; $i++) {
            $pivot = $i;
            for ($j = $i + 1; $j < $size; $j++) {
                if (abs($matrix[$j][$i]) > abs($matrix[$pivot][$i])) {
                    $pivot = $j;
                }
            }
            [$matrix[$i], $matrix[$pivot]] = [$matrix[$pivot], $matrix[$i]];
            [$values[$i], $values[$pivot]] = [$values[$pivot], $values[$i]];
            $scale = $matrix[$i][$i];
            for ($j = $i; $j < $size; $j++) {
                $matrix[$i][$j] /= $scale;
            }
            $values[$i] /= $scale;
            for ($row = 0; $row < $size; $row++) {
                if ($row === $i) {
                    continue;
                }
                $factor = $matrix[$row][$i];
                for ($column = $i; $column < $size; $column++) {
                    $matrix[$row][$column] -= $factor * $matrix[$i][$column];
                }
                $values[$row] -= $factor * $values[$i];
            }
        }

        return $values;
    }

    private function project(array $features, array $coefficients): array
    {
        $projections = [];
        foreach ($coefficients as $metric => $weights) {
            $value = 0.0;
            foreach ($features as $i => $feature) {
                $value += $feature * $weights[$i];
            }
            $projections[$metric] = max(0, $value);
        }

        return $projections;
    }

    public function residuals(array $fit, array $examples): array
    {
        $marginSquares = 0.0;
        $totalSquares = 0.0;
        foreach ($examples as $game) {
            [$homeProjection, $awayProjection] = $this->teamProjections($fit, $game);
            $home = $homeProjection['points'] - $game['home_result']['points'];
            $away = $awayProjection['points'] - $game['away_result']['points'];
            $marginSquares += ($home - $away) ** 2;
            $totalSquares += ($home + $away) ** 2;
        }
        $count = max(1, count($examples));

        return ['margin_deviation' => max(5, sqrt($marginSquares / $count)), 'total_deviation' => max(5, sqrt($totalSquares / $count))];
    }

    public function calibrate(array $fit, array $validation): array
    {
        $fit = [...$fit, ...$this->residuals($fit, $validation)];
        $observations = ['moneyline' => [], 'spread' => [], 'total' => []];
        $estimates = app(MarketEstimateService::class);
        foreach ($validation as $game) {
            $prediction = $this->projection($fit, $game);
            $margin = $game['home_result']['points'] - $game['away_result']['points'];
            $total = $game['home_result']['points'] + $game['away_result']['points'];
            $spread = (float) ($game['spread_line'] ?? 3.5);
            $totalLine = (float) ($game['total_line'] ?? 44.5);
            foreach (['moneyline' => [0.0, $margin, 'home'], 'spread' => [-$spread, $margin, 'home'], 'total' => [$totalLine, $total, 'over']] as $market => [$anchor, $actual, $selection]) {
                $offsets = $market === 'moneyline' ? [0] : [-6, -3, 0, 3, 6];
                foreach ($offsets as $offset) {
                    $line = $anchor + $offset;
                    $outcome = $market === 'total' ? $actual - $line : $actual + $line;
                    if ($outcome == 0) {
                        continue;
                    }
                    $probability = $estimates->estimate(['market' => $market, 'selection' => $selection, 'line' => $line, 'odds' => 2.0], $prediction)['conditional_win_probability'];
                    $observations[$market][] = ['probability' => $probability, 'outcome' => (int) ($outcome > 0)];
                }
            }
        }

        return ['margin_deviation' => $fit['margin_deviation'], 'total_deviation' => $fit['total_deviation'],
            'calibrators' => array_map(fn (array $rows): ?array => app(ProbabilityCalibration::class)->fit($rows), $observations)];
    }

    public function projection(array $fit, array $inputs): array
    {
        [$home, $away] = $this->teamProjections($fit, $inputs);

        return [
            'version' => self::VERSION, 'home_mean' => $home['points'], 'away_mean' => $away['points'],
            'home' => array_map(fn (float $value): float => round($value, 2), $home),
            'away' => array_map(fn (float $value): float => round($value, 2), $away),
            'sample_home' => $inputs['sample_home'], 'sample_away' => $inputs['sample_away'],
            'sample_league' => $inputs['sample_league'], 'training_games' => $fit['training_games'],
            'margin_deviation' => $fit['margin_deviation'], 'total_deviation' => $fit['total_deviation'],
            'ridge' => $fit['ridge'], 'weather_applied' => $inputs['weather_applied'],
            'advanced_weight' => $inputs['legacy'] !== null ? $fit['advanced_weight'] : 1.0,
            'calibrators' => $fit['calibrators'] ?? [],
            'home_efficiency' => round($inputs['home_profile']['own']['epa_per_play'], 3),
            'away_efficiency' => round($inputs['away_profile']['own']['epa_per_play'], 3),
            'home_defensive_efficiency' => round($inputs['home_profile']['opponent']['epa_per_play'], 3),
            'away_defensive_efficiency' => round($inputs['away_profile']['opponent']['epa_per_play'], 3),
            'home_rest' => round($inputs['home_profile']['rest'], 1), 'away_rest' => round($inputs['away_profile']['rest'], 1),
            'legacy_baseline' => $inputs['legacy'],
        ];
    }

    /** @return array<int, array{home: float, away: float}> */
    public function validationResidualPairs(int $season, int $cutoff): array
    {
        $history = array_values(array_filter($this->history($cutoff), fn (array $game): bool => $game['season'] < $season));
        $examples = $this->examples($history);
        $validationSeason = collect($examples)->max('season');
        $validation = array_values(array_filter($examples, fn (array $game): bool => $game['season'] === $validationSeason));
        $training = array_values(array_filter($examples, fn (array $game): bool => $game['season'] < $validationSeason));
        if (count($validation) < 100 || ($fit = $this->fit($training)) === null) {
            return [];
        }
        $fit = $this->blend($fit, self::ADVANCED_WEIGHT, $training);

        return array_map(function (array $game) use ($fit): array {
            [$home, $away] = $this->teamProjections($fit, $game);

            return ['home' => $game['home_result']['points'] - $home['points'], 'away' => $game['away_result']['points'] - $away['points']];
        }, $validation);
    }

    private function teamProjections(array $fit, array $inputs): array
    {
        $home = $this->project($inputs['home_features'], $fit['coefficients']);
        $away = $this->project($inputs['away_features'], $fit['coefficients']);
        if ($inputs['legacy'] !== null) {
            $weight = $fit['advanced_weight'];
            $home['points'] = $weight * $home['points'] + (1 - $weight) * $inputs['legacy']['home_mean'];
            $away['points'] = $weight * $away['points'] + (1 - $weight) * $inputs['legacy']['away_mean'];
        }

        return [$home, $away];
    }

    public function predict(NflGame $game, array $detail): ?array
    {
        if ($game->stage === 'Pre Season') {
            return null;
        }
        $game->loadMissing('homeTeam', 'awayTeam');
        $home = self::teamCode($game->homeTeam->name);
        $away = self::teamCode($game->awayTeam->name);
        if ($home === null || $away === null) {
            return null;
        }
        $cutoff = min(now()->timestamp, $game->kickoff_at->timestamp);
        $history = $this->history($cutoff);
        $examples = $this->examples($history);
        $fit = $this->fit($examples);
        if ($fit === null) {
            return null;
        }
        $fit = $this->blend($fit, self::ADVANCED_WEIGHT, $examples);

        $calibrationSeason = (int) collect($examples)->where('season', '<', $game->season)->max('season');
        $calibration = array_values(array_filter($examples, fn (array $row): bool => $row['season'] === $calibrationSeason));
        $earlier = array_values(array_filter($examples, fn (array $row): bool => $row['season'] < $calibrationSeason));
        if (count($calibration) >= 200 && ($earlierFit = $this->fit($earlier)) !== null) {
            $fit = [...$fit, ...$this->calibrate($this->blend($earlierFit, self::ADVANCED_WEIGHT, $earlier), $calibration)];
        }

        $state = $this->emptyState();
        foreach ($history as $row) {
            $this->observe($state, $row);
        }
        $scheduled = DB::table('nfl_model_games')->where('season', $game->season)->where('home_team', $home)->where('away_team', $away)
            ->whereBetween('kickoff_at', [$game->kickoff_at->subHours(6)->utc()->toDateTimeString(), $game->kickoff_at->addHours(6)->utc()->toDateTimeString()])->first();
        $weather = $detail['weather']['forecast'] ?? null;
        if ($weather && CarbonImmutable::parse($weather['observed_at'])->timestamp > $cutoff) {
            $weather = null;
        }
        $inputs = $this->inputs($state, [
            'home' => $home, 'away' => $away, 'season' => $game->season, 'neutral' => (bool) ($scheduled->neutral_site ?? false),
            'kickoff' => $game->kickoff_at->timestamp, 'roof' => $detail['weather']['roof'] ?? null,
            'temperature_c' => $weather['temperature_c'] ?? null, 'wind_kmh' => $weather['wind_kmh'] ?? null,
        ]);
        if ($inputs === null) {
            return null;
        }

        return [
            ...$this->projection($fit, $inputs),
            'as_of' => CarbonImmutable::createFromTimestampUTC($cutoff)->toIso8601String(),
            'latest_result_at' => CarbonImmutable::createFromTimestampUTC($history[array_key_last($history)]['kickoff'])->toIso8601String(),
            'source' => 'nflverse', 'injuries' => 'Disponibilidad considerada en el contexto y las proyecciones individuales; sin ajuste numérico de puntos por lesión.',
            'player_projections' => $this->playerProjections($game, $detail, $home, $away, $cutoff),
        ];
    }

    public function playerProjections(NflGame $game, array $detail, string $home, string $away, int $cutoff): array
    {
        $names = collect(data_get($detail, 'odds.player', []))->pluck('player_name')->filter()->unique()->values()->all();
        if ($names === []) {
            return [];
        }
        $keys = array_map(self::playerKey(...), $names);
        $rows = DB::table('nfl_model_player_games as p')->join('nfl_model_games as g', 'p.game_id', '=', 'g.game_id')
            ->whereIn('p.player_key', $keys)->whereIn('p.team', [$home, $away])
            ->whereBetween('g.kickoff_at', [CarbonImmutable::createFromTimestampUTC($cutoff)->subYear()->toDateTimeString(), CarbonImmutable::createFromTimestampUTC($cutoff)->subHours(8)->toDateTimeString()])
            ->orderByDesc('g.kickoff_at')->get(['p.player_id', 'p.player_key', 'p.player_name', 'p.team', 'p.stats', 'g.kickoff_at']);
        $injuries = collect(['home', 'away'])->flatMap(function (string $side) use ($detail, $game, $cutoff): array {
            $observed = data_get($detail, 'updates.injuries_'.$side);
            if (! $game->isPregame() && (! $observed || CarbonImmutable::parse($observed)->timestamp > $cutoff)) {
                return [];
            }

            return data_get($detail, 'injuries.'.$side, []);
        })->filter(fn (array $injury): bool => filled($injury['name'] ?? null))->keyBy(fn (array $injury): string => self::playerKey($injury['name']));
        $projections = [];
        foreach ($rows->groupBy('player_key') as $key => $games) {
            if ($games->pluck('player_id')->unique()->count() !== 1 || $games->pluck('team')->unique()->count() !== 1) {
                continue;
            }
            $recent = $games->take(12)->values();
            $profile = $this->playerProfile($recent->map(fn ($row): array => json_decode($row->stats, true))->all());
            if ($profile === null || CarbonImmutable::parse($recent[0]->kickoff_at, 'UTC')->lt(CarbonImmutable::createFromTimestampUTC($cutoff)->subDays(60))) {
                continue;
            }
            $injury = $injuries->get($key);
            $status = $injury['status'] ?? null;
            $projections[$key] = [
                ...$profile, 'player_name' => $recent[0]->player_name, 'team' => $recent[0]->team,
                'injury_status' => $status, 'available' => ! preg_match('/out|doubtful|questionable|injured reserve|inactive|suspended/i', (string) $status),
                'conditional_on_playing' => true,
            ];
        }

        return $projections;
    }

    public function playerProfile(array $recent): ?array
    {
        if (count($recent) < self::MINIMUM_TEAM_GAMES) {
            return null;
        }
        $samples = [];
        foreach ($recent as $index => $stats) {
            foreach ($this->playerMetrics($stats) as $market => $value) {
                if ($value !== null) {
                    $samples[$market][] = ['value' => $value, 'weight' => 0.85 ** $index];
                }
            }
        }
        $means = [];
        foreach ($samples as $market => $values) {
            $weight = array_sum(array_column($values, 'weight'));
            $means[$market] = round(array_sum(array_map(fn (array $row): float => $row['value'] * $row['weight'], $values)) / $weight, 2);
        }

        return ['sample_player' => count($recent), 'means' => $means, 'samples' => $samples];
    }

    public function playerMetrics(array $stats): array
    {
        $combined = isset($stats['rushing_yards'], $stats['receiving_yards']) ? $stats['rushing_yards'] + $stats['receiving_yards'] : null;
        $touchdowns = isset($stats['rushing_tds'], $stats['receiving_tds'], $stats['special_teams_tds'])
            ? $stats['rushing_tds'] + $stats['receiving_tds'] + $stats['special_teams_tds'] : null;

        return [
            'Yardas terrestres' => $stats['rushing_yards'] ?? null,
            'Yardas de recepción' => $stats['receiving_yards'] ?? null,
            'Yardas terrestres + yardas de recepción' => $combined,
            'Acarreos' => $stats['carries'] ?? null, 'Recepciones' => $stats['receptions'] ?? null,
            'Touchdowns por jugadores' => $touchdowns, 'Player Passing Yards' => $stats['passing_yards'] ?? null,
            'Player Passing Touchdowns' => $stats['passing_tds'] ?? null, 'Player Passing Completions' => $stats['completions'] ?? null,
            'Player Interceptions' => $stats['passing_interceptions'] ?? null,
        ];
    }

    public function playerEstimate(array $quote, ?array $profile, bool $calibrate = true, ?array $calibrators = null): ?array
    {
        $samples = $profile['samples'][$quote['market']] ?? [];
        if ($profile === null || ($profile['available'] ?? true) === false || count($samples) < self::MINIMUM_TEAM_GAMES
            || ! is_numeric($quote['line'] ?? null) || ! in_array($quote['selection'] ?? null, ['over', 'under', 'at_least'], true)) {
            return null;
        }
        $win = 1.0;
        $loss = 1.0;
        $push = 0.0;
        foreach ($samples as $sample) {
            $margin = $sample['value'] - $quote['line'];
            if ($quote['selection'] === 'at_least') {
                $margin = $margin >= 0 ? 1 : -1;
            } elseif ($quote['selection'] === 'under') {
                $margin = -$margin;
            }
            if ($margin > 0) {
                $win += $sample['weight'];
            } elseif ($margin < 0) {
                $loss += $sample['weight'];
            } else {
                $push += $sample['weight'];
            }
        }
        $total = $win + $loss + $push;
        $conditional = $win / ($win + $loss);
        $calibration = $calibrate ? ($calibrators ?? self::PLAYER_CALIBRATION)[$quote['market']] ?? null : null;
        if ($quote['market'] === 'Touchdowns por jugadores' && ! (($quote['selection'] === 'at_least' && (float) $quote['line'] === 1.0) || (float) $quote['line'] === 0.5)) {
            $calibration = null;
        }
        if ($calibration !== null) {
            $reverse = $quote['selection'] === 'under';
            $probability = app(ProbabilityCalibration::class)->apply($reverse ? 1 - $conditional : $conditional, $calibration);
            $conditional = $reverse ? 1 - $probability : $probability;
        }
        $pushProbability = $push / $total;
        $winProbability = (1 - $pushProbability) * $conditional;
        $lossProbability = (1 - $pushProbability) * (1 - $conditional);

        return [
            'version' => self::PLAYER_VERSION, 'sample_home' => 0, 'sample_away' => 0, 'sample_player' => count($samples),
            'projection' => $profile['means'][$quote['market']], 'conditional_on_playing' => true,
            'win_probability' => round($winProbability, 5), 'push_probability' => round($pushProbability, 5),
            'conditional_win_probability' => round($conditional, 5),
            'expected_return' => round($winProbability * ($quote['odds'] - 1) - $lossProbability, 5),
            'calibrated' => $calibration !== null,
        ];
    }
}
