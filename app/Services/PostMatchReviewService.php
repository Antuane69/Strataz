<?php

namespace App\Services;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PostMatchReviewService
{
    public const VERSION = 1;

    public function __construct(private PickSettlementService $nfl, private NflPlayerMarketService $players, private FootballMarketService $football) {}

    public function refresh(NflGame|FootballFixture $match): bool
    {
        return DB::transaction(function () use ($match): bool {
            $stored = $match->newQuery()->whereKey($match->id)->lockForUpdate()->first();
            if ($stored === null || ! $this->eligible($stored)) {
                return false;
            }
            $review = $this->build($stored);
            if ($review === null) {
                return false;
            }
            $hash = hash('sha256', json_encode($review, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
            if (data_get($stored->post_match_review, 'fingerprint') === $hash) {
                return false;
            }
            $stored->update([
                'post_match_review' => [...$review, 'fingerprint' => $hash],
                'post_match_reviewed_at' => now(),
            ]);

            return true;
        }, 3);
    }

    public function eligible(NflGame|FootballFixture $match): bool
    {
        return $match->finalized_at !== null && is_array($match->final_snapshot)
            && ($match instanceof NflGame ? in_array($match->status, ['FT', 'AOT'], true) : ($match->status === 'FT' && $match->league_id === (int) config('pixelstats.football.league')));
    }

    public function publicReview(NflGame|FootballFixture $match): ?array
    {
        if (! $this->eligible($match) || $match->post_match_review === null) {
            return null;
        }

        return [...collect($match->post_match_review)->except('fingerprint')->all(), 'reviewed_at' => $match->post_match_reviewed_at?->toIso8601String()];
    }

    private function build(NflGame|FootballFixture $match): ?array
    {
        $snapshot = $match->final_snapshot;
        $isNfl = $match instanceof NflGame;
        $home = data_get($snapshot, $isNfl ? 'game.scores.home.total' : 'fixture.score.fulltime.home');
        $away = data_get($snapshot, $isNfl ? 'game.scores.away.total' : 'fixture.score.fulltime.away');
        if (! is_numeric($home) || ! is_numeric($away) || $home < 0 || $away < 0) {
            return null;
        }
        $home = (int) $home;
        $away = (int) $away;
        $winner = $home > $away ? 'home' : ($home < $away ? 'away' : 'draw');
        $detail = $snapshot['detail'] ?? [];
        $statistics = collect($detail['game_stats'] ?? [])->filter(fn ($row): bool => is_array($row) && is_string($row['label'] ?? null))
            ->map(fn (array $row): array => ['label' => $row['label'], 'home' => $row['home'] ?? null, 'away' => $row['away'] ?? null])->values()->all();
        $analyses = $match->analyses()->with(['picks' => fn ($query) => $query->orderBy('id')])->orderByDesc('generated_at')->orderByDesc('id')->get();
        $pregame = $analyses->filter(fn ($analysis): bool => $this->mode($match, $analysis) === 'pregame');
        $retrospective = $analyses->filter(fn ($analysis): bool => $this->mode($match, $analysis) === 'retrospective');
        $analysis = $pregame->first(fn ($analysis): bool => $analysis->picks->isNotEmpty()) ?? $pregame->first()
            ?? $retrospective->first(fn ($analysis): bool => $analysis->picks->isNotEmpty()) ?? $retrospective->first()
            ?? $analyses->first();
        $mode = $analysis ? $this->mode($match, $analysis) : 'none';
        $forecast = $analysis ? $this->forecast($analysis, $mode) : null;
        $picks = $analysis ? $analysis->picks->map(fn ($pick): array => $this->pick($match, $pick, $home, $away, $mode))->values()->all() : [];
        $counts = array_fill_keys(['won', 'lost', 'push', 'void', 'unresolved'], 0);
        foreach ($picks as $pick) {
            $counts[array_key_exists($pick['result'], $counts) ? $pick['result'] : 'unresolved']++;
        }
        $metrics = $analysis ? $this->metrics($match, $analysis, $home, $away, $statistics) : [];
        $samples = collect($picks)->where('eligible_for_calibration', true)->values();

        return [
            'version' => self::VERSION, 'mode' => $mode, 'confirmed_at' => $snapshot['confirmed_at'] ?? $match->finalized_at->toIso8601String(),
            'score' => ['home' => $home, 'away' => $away, 'total' => $home + $away, 'winner' => $winner],
            'forecast' => $forecast, 'counts' => $counts, 'picks' => $picks, 'statistics' => $statistics, 'metrics' => $metrics,
            'observations' => $this->observations($statistics, $winner, $isNfl),
            'learning' => ['eligible' => $mode === 'pregame', 'individual_results' => collect($picks)->where('eligible_for_learning', true)->count(),
                'calibration_count' => $samples->count(), 'mean_brier' => $samples->isEmpty() ? null : round($samples->avg('brier'), 6)],
        ];
    }

    private function mode(NflGame|FootballFixture $match, GameAnalysis|FootballAnalysis $analysis): string
    {
        $snapshot = $analysis->input_snapshot ?? [];
        if (MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis)) !== null) {
            return 'rescheduled';
        }

        return $analysis->generated_at->lt($match->kickoff_at) && ($snapshot['mode'] ?? null) !== 'retrospective' && data_get($analysis->content, 'mode') !== 'retrospective' ? 'pregame' : 'retrospective';
    }

    private function forecast(GameAnalysis|FootballAnalysis $analysis, string $mode): array
    {
        $model = $analysis instanceof GameAnalysis ? data_get($analysis->input_snapshot, 'sports_data.point_model') : data_get($analysis->input_snapshot, 'goal_model');

        return [
            'analysis_id' => $analysis->id, 'generated_at' => $analysis->generated_at->toIso8601String(), 'mode' => $mode,
            'headline' => data_get($analysis->content, 'headline'),
            'summary' => data_get($analysis->content, 'summary'),
            'factors' => array_values(array_filter((array) data_get($analysis->content, 'factors', []), 'is_string')),
            'model_version' => data_get($model, 'version'),
            'sample_home' => data_get($model, 'sample_home'), 'sample_away' => data_get($model, 'sample_away'),
        ];
    }

    private function pick(NflGame|FootballFixture $match, GamePick|FootballPick $pick, int $home, int $away, string $mode): array
    {
        $legs = $pick->type === 'parlay' ? ($pick->legs ?? []) : [[...$pick->only(['market', 'selection', 'line', 'odds', 'bookmaker']), ...($pick->legs[0] ?? [])]];
        $legs = array_map(fn (array $leg): array => $this->leg($match, $leg, $home, $away), $legs);
        if ($mode === 'rescheduled') {
            $legs = array_map(fn (array $leg): array => [...$leg, 'result' => 'unresolved'], $legs);
        }
        $result = $mode === 'rescheduled' ? 'unresolved' : $pick->result;
        $first = $legs[0] ?? [];
        $eligible = $mode === 'pregame' && $pick->type === 'individual' && in_array($pick->result, ['won', 'lost'], true) && ($first['result'] ?? null) === $pick->result;
        $probability = $first['probability'] ?? null;
        $calibration = $eligible && $probability !== null && filled($first['model_version'] ?? null);

        return [
            'pick_id' => $pick->id, 'type' => $pick->type, 'market' => $pick->market,
            'result' => $result, 'reasoning' => $pick->reasoning, 'risk' => $pick->risk,
            'odds' => $pick->odds, 'bookmaker' => $pick->bookmaker, 'legs' => $legs,
            'settled_at' => $mode === 'rescheduled' ? null : $pick->settled_at?->toIso8601String(),
            'eligible_for_learning' => $eligible, 'eligible_for_calibration' => $calibration,
            'brier' => $calibration ? round(($probability - ($pick->result === 'won' ? 1 : 0)) ** 2, 6) : null,
        ];
    }

    private function leg(NflGame|FootballFixture $match, array $leg, int $home, int $away): array
    {
        $snapshot = $match->final_snapshot;
        $market = $leg['market'] ?? '';
        $side = $leg['selection'] ?? '';
        $detail = $snapshot['detail'] ?? [];
        $observed = null;
        $observedLabel = 'Dato final';
        if ($match instanceof NflGame) {
            $result = $this->nfl->outcome($leg, $home, $away, $detail);
            [$observed, $observedLabel] = match ($market) {
                'moneyline' => [$home.' – '.$away, 'Marcador final (local – visitante)'],
                'spread' => [match ($side) {
                    'home' => $home - $away, 'away' => $away - $home, default => null
                }, 'Margen del equipo seleccionado'],
                'total' => [$home + $away, 'Puntos totales'],
                default => [$this->players->observedValue($leg, $detail), $market],
            };
        } else {
            $row = $snapshot['fixture'] ?? [];
            $result = $this->football->outcome($leg, $home, $away, $row);
            $family = $this->football->family($market);
            if (str_starts_with($market, 'player_')) {
                $observation = $this->football->playerObservation($leg, $row);
                $observed = $observation['value'];
                $observedLabel = match ($family) {
                    'goals' => 'Goles del jugador', 'shots' => 'Tiros del jugador', 'shots_on_target' => 'Tiros a puerta del jugador', default => 'Estadística del jugador'
                };
                if ($observation['minutes'] === 0) {
                    $observed = '0 minutos';
                    $observedLabel = 'Participación';
                }
            } elseif ($family === 'goals') {
                [$observed, $observedLabel] = $market === 'goals_total' ? [$home + $away, 'Goles totales'] : [$home.' – '.$away, 'Marcador final (local – visitante)'];
            } elseif ($family !== null) {
                $counts = $this->football->teamCounts($row, $family);
                $label = match ($family) {
                    'corners' => 'Tiros de esquina', 'shots' => 'Tiros', 'shots_on_target' => 'Tiros a puerta', default => 'Estadística'
                };
                [$observed, $observedLabel] = match (true) {
                    str_starts_with($market, 'team_') => [$this->football->observedTeamCount($leg, $row), $label.' del equipo'],
                    str_ends_with($market, '_1x2') => [$counts ? implode(' – ', $counts) : null, $label.' (local – visitante)'],
                    default => [$counts ? array_sum($counts) : null, $label.' totales'],
                };
            }
        }
        $probability = data_get($leg, 'estimate.conditional_win_probability');
        $probability = is_numeric($probability) && $probability >= 0 && $probability <= 1 ? (float) $probability : null;
        $reference = null;
        if (is_numeric($observed) && is_numeric($leg['line'] ?? null) && ($market === 'spread' || in_array($side, ['over', 'under', 'at_least'], true))) {
            $reference = $market === 'spread' ? -(float) $leg['line'] : (float) $leg['line'];
        }

        return [
            ...collect($leg)->only(['market', 'selection', 'line', 'team_side', 'player_name', 'player_id', 'odds', 'bookmaker', 'observed_at'])->all(),
            'result' => $result, 'observed' => $observed, 'observed_label' => $observedLabel,
            'reference_value' => $reference, 'line_difference' => $reference === null ? null : round((float) $observed - $reference, 2),
            'probability' => $probability, 'model_version' => data_get($leg, 'estimate.version'),
            'expected_return' => data_get($leg, 'estimate.expected_return'), 'projection' => data_get($leg, 'estimate.projection'),
        ];
    }

    private function metrics(NflGame|FootballFixture $match, GameAnalysis|FootballAnalysis $analysis, int $home, int $away, array $statistics): array
    {
        $input = $analysis->input_snapshot ?? [];
        $isNfl = $match instanceof NflGame;
        $model = $isNfl ? data_get($input, 'sports_data.point_model') : data_get($input, 'goal_model');
        $cutoff = $analysis->generated_at->min($match->kickoff_at);
        foreach (['as_of', 'latest_result_at'] as $timestamp) {
            $asOf = data_get($model, $timestamp);
            if (is_string($asOf)) {
                try {
                    if (CarbonImmutable::parse($asOf)->gt($cutoff)) {
                        $model = null;
                    }
                } catch (\Exception) {
                    $model = null;
                }
            }
        }
        $metrics = [];
        $stats = collect($statistics)->keyBy('label');
        foreach (['home' => $home, 'away' => $away] as $side => $points) {
            $expected = data_get($model, $isNfl ? $side.'.points' : 'expected_'.$side.'_goals');
            $this->addMetric($metrics, $side, $isNfl ? 'Puntos' : 'Goles', $expected, $points, 'model');
            if ($isNfl) {
                $this->addMetric($metrics, $side, 'Yardas aéreas', data_get($model, $side.'.passing_yards'), data_get($stats->get('Yardas aéreas'), $side), 'model');
                $this->addMetric($metrics, $side, 'Yardas terrestres', data_get($model, $side.'.rushing_yards'), data_get($stats->get('Yardas terrestres'), $side), 'model');
            }
            $recent = data_get($input, ($isNfl ? 'sports_data.recent.' : 'data.recent.').$side, []);
            $team = $side === 'home' ? $match->homeTeam->external_id : $match->awayTeam->external_id;
            $scores = $this->previousScores((array) $recent, $team, $cutoff);
            if ($scores !== []) {
                $this->addMetric($metrics, $side, ($isNfl ? 'Puntos' : 'Goles').' anotados', array_sum(array_column($scores, 'for')) / count($scores), $points, 'recent', count($scores));
                $this->addMetric($metrics, $side, ($isNfl ? 'Puntos' : 'Goles').' recibidos', array_sum(array_column($scores, 'against')) / count($scores), $side === 'home' ? $away : $home, 'recent', count($scores));
            }
        }
        $this->addMetric($metrics, 'match', $isNfl ? 'Puntos totales' : 'Goles totales',
            is_numeric(data_get($model, $isNfl ? 'home.points' : 'expected_home_goals')) && is_numeric(data_get($model, $isNfl ? 'away.points' : 'expected_away_goals'))
                ? (float) data_get($model, $isNfl ? 'home.points' : 'expected_home_goals') + (float) data_get($model, $isNfl ? 'away.points' : 'expected_away_goals') : null, $home + $away, 'model');

        return $metrics;
    }

    private function observations(array $statistics, string $winner, bool $isNfl): array
    {
        $labels = $isNfl ? ['Yardas totales', 'Yardas por jugada', 'Pérdidas de balón'] : ['Tiros totales', 'Tiros a puerta', 'Goles esperados (xG)', 'Tiros de esquina'];
        $observations = [];
        foreach ($statistics as $stat) {
            if (! in_array($stat['label'], $labels, true) || ! is_numeric($stat['home']) || ! is_numeric($stat['away']) || (float) $stat['home'] === (float) $stat['away']) {
                continue;
            }
            $lowerIsBetter = $stat['label'] === 'Pérdidas de balón';
            $leader = (($stat['home'] > $stat['away']) !== $lowerIsBetter) ? 'home' : 'away';
            $observations[] = [
                'label' => $stat['label'], 'home' => (float) $stat['home'], 'away' => (float) $stat['away'],
                'leader' => $leader, 'lower_is_better' => $lowerIsBetter,
                'relation' => $winner === 'draw' ? 'draw' : ($winner === $leader ? 'aligned' : 'contrast'),
            ];
        }

        return $observations;
    }

    private function addMetric(array &$metrics, string $side, string $label, mixed $expected, mixed $actual, string $source, ?int $sample = null): void
    {
        if (! is_numeric($expected) || ! is_numeric($actual)) {
            return;
        }
        $metrics[] = ['side' => $side, 'label' => $label, 'expected' => round((float) $expected, 2), 'actual' => (float) $actual,
            'difference' => round((float) $actual - (float) $expected, 2), 'source' => $source, 'sample' => $sample];
    }

    private function previousScores(array $recent, int $team, CarbonImmutable $kickoff): array
    {
        $scores = [];
        foreach ($recent as $row) {
            if (! is_array($row) || ! is_numeric($row['home_score'] ?? null) || ! is_numeric($row['away_score'] ?? null) || ! is_string($row['kickoff_at'] ?? null)) {
                continue;
            }
            try {
                if (CarbonImmutable::parse($row['kickoff_at'])->gte($kickoff)) {
                    continue;
                }
            } catch (\Exception) {
                continue;
            }
            if ((int) ($row['home_id'] ?? 0) === $team) {
                $scores[] = ['for' => (float) $row['home_score'], 'against' => (float) $row['away_score']];
            } elseif ((int) ($row['away_id'] ?? 0) === $team) {
                $scores[] = ['for' => (float) $row['away_score'], 'against' => (float) $row['home_score']];
            }
        }

        return $scores;
    }
}
