<?php

namespace App\Services;

use App\Models\FootballPick;
use App\Models\GamePick;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class PickPerformanceService
{
    public const MIN_CALIBRATION_SAMPLE = 20;

    public const PAGE_SIZE = 12;

    public function __construct(private OddsHistoryService $oddsHistory) {}

    /** @return Collection<int, array> */
    private function records(string $league, ?CarbonImmutable $start = null, ?CarbonImmutable $end = null): Collection
    {
        $nfl = $league === 'nfl';
        $analysis = $nfl ? 'gameAnalysis' : 'footballAnalysis';
        $match = $nfl ? 'nflGame' : 'footballFixture';
        $analysisId = $nfl ? 'game_analysis_id' : 'football_analysis_id';
        $matchId = $nfl ? 'nfl_game_id' : 'football_fixture_id';
        $path = $analysis.'.'.$match;
        $query = $nfl ? GamePick::query() : FootballPick::query();
        $picks = $query->select(['id', $analysisId, 'type', 'market', 'selection', 'line', 'odds', 'bookmaker', 'legs', 'fingerprint', 'result', 'settled_at'])
            ->whereHas($path, function ($query) use ($nfl, $start, $end): void {
                if (! $nfl) {
                    $query->where('league_id', config('pixelstats.football.league'));
                }
                if ($start !== null) {
                    $query->where('kickoff_at', '>=', $start->utc());
                }
                if ($end !== null) {
                    $query->where('kickoff_at', '<', $end->utc());
                }
            })
            ->with([$analysis.':id,'.$matchId.',generated_at,input_snapshot,content', $path.':id,kickoff_at,status,home_team_id,away_team_id',
                $path.'.homeTeam:id,name', $path.'.awayTeam:id,name'])
            ->orderBy('id')->get()
            ->unique(fn ($pick): string => $pick->{$analysis}->{$matchId}.'|'.(MatchSchedule::date(MatchSchedule::originalKickoff($pick->{$analysis}))?->timestamp ?? 'unknown').'|'.$pick->fingerprint);

        return $picks->map(fn ($pick): array => $this->record($pick))->values();
    }

    private function record(GamePick|FootballPick $pick): array
    {
        $nfl = $pick instanceof GamePick;
        $analysis = $nfl ? $pick->gameAnalysis : $pick->footballAnalysis;
        $match = $nfl ? $analysis->nflGame : $analysis->footballFixture;
        $originalKickoff = MatchSchedule::date(MatchSchedule::originalKickoff($analysis));
        $reviewReason = MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis));
        $result = $reviewReason !== null ? 'unresolved' : $pick->result;
        $retrospective = $pick->result === 'retrospective' || $analysis->generated_at->gte($originalKickoff ?? $match->kickoff_at)
            || data_get($analysis->content, 'mode') === 'retrospective' || data_get($analysis->input_snapshot, 'mode') === 'retrospective';
        $settled = in_array($result, ['won', 'lost', 'push', 'void'], true);
        $quoted = $settled && is_numeric($pick->odds) && $pick->odds > 1;
        $profit = $quoted ? match ($result) {
            'won' => $pick->odds - 1,
            'lost' => -1,
            default => 0,
        } : null;
        $sameKickoff = $originalKickoff?->eq($match->kickoff_at) ?? false;
        $probability = data_get($pick->legs, '0.estimate.conditional_win_probability');
        $probability = is_numeric($probability) && $probability >= 0 && $probability <= 1 ? (float) $probability : null;
        $version = data_get($pick->legs, '0.estimate.version');
        $version = is_string($version) && filled($version) ? $version : null;
        $calibrationEligible = ! $retrospective && $sameKickoff && $pick->type === 'individual' && in_array($result, ['won', 'lost'], true)
            && $probability !== null && $version !== null;
        $legs = $pick->type === 'parlay' ? ($pick->legs ?? []) : [[...$pick->only(['market', 'selection', 'line']), ...($pick->legs[0] ?? [])]];

        return [
            'id' => $pick->id, 'match_id' => $match->id, 'league' => $nfl ? 'nfl' : 'football', 'home' => ['name' => $match->homeTeam->name], 'away' => ['name' => $match->awayTeam->name],
            'kickoff_at' => $match->kickoff_at->utc()->toIso8601String(), 'generated_at' => $analysis->generated_at->utc()->toIso8601String(), 'settled_at' => $reviewReason === null ? $pick->settled_at?->utc()->toIso8601String() : null,
            'type' => $pick->type, 'market' => $pick->market, 'result' => $result, 'origin' => $retrospective ? 'retrospective' : 'pregame',
            'odds' => $pick->odds, 'bookmaker' => $pick->bookmaker, 'profit' => $profit,
            'legs' => array_map(fn (array $leg): array => Arr::only($leg, ['market', 'selection', 'line', 'player_name', 'team_side']), $legs),
            'probability' => $pick->type === 'individual' ? $probability : null, 'model_version' => $pick->type === 'individual' ? $version : null,
            'brier_error' => $calibrationEligible ? ($probability - ($result === 'won' ? 1 : 0)) ** 2 : null,
            'clv_comparison' => ! $retrospective && $sameKickoff ? $this->oddsHistory->pickComparison($pick) : null,
        ];
    }

    public function summarize(Collection $records): array
    {
        $won = $records->where('result', 'won')->count();
        $lost = $records->where('result', 'lost')->count();
        $push = $records->where('result', 'push')->count();
        $void = $records->where('result', 'void')->count();
        $evaluated = $won + $lost + $push + $void;
        $retrospective = $records->where('origin', 'retrospective')->count();
        $quoted = $records->whereNotNull('profit')->count();
        $profit = $records->sum('profit');
        $estimated = $records->whereNotNull('brier_error');

        return [
            'total' => $records->count(), 'evaluated' => $evaluated, 'won' => $won, 'lost' => $lost, 'push' => $push, 'void' => $void, 'pending' => $records->count() - $evaluated,
            'pregame' => $records->count() - $retrospective, 'retrospective' => $retrospective,
            'accuracy' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 1) : null,
            'quoted' => $quoted, 'profit' => $quoted > 0 ? round($profit, 2) : null, 'roi' => $quoted > 0 ? round($profit / $quoted * 100, 1) : null,
            'calibration_count' => $estimated->count(), 'brier' => $estimated->count() >= self::MIN_CALIBRATION_SAMPLE ? round($estimated->avg('brier_error'), 4) : null,
            ...$this->oddsHistory->summarize($records->pluck('clv_comparison')),
        ];
    }

    public function summary(string $league): array
    {
        $records = $this->records($league);

        return ['all' => $this->summarize($records), 'markets' => $records->groupBy('market')->map(fn ($group): array => $this->summarize($group))->all(),
            'from' => $records->min('generated_at'), 'to' => $records->max('generated_at')];
    }

    public function report(string $league, array $filters, string $timezone, int $page = 1): array
    {
        $start = $filters['from'] === null ? null : CarbonImmutable::parse($filters['from'], $timezone)->startOfDay();
        $end = $filters['to'] === null ? null : CarbonImmutable::parse($filters['to'], $timezone)->startOfDay()->addDay();
        $records = $this->records($league, $start, $end);
        $markets = $records->pluck('market')->unique()->sort()->values()->all();
        $records = $records->filter(fn (array $record): bool => ($filters['origin'] === 'all' || $record['origin'] === $filters['origin'])
            && ($filters['type'] === 'all' || $record['type'] === $filters['type']) && ($filters['market'] === null || $record['market'] === $filters['market']))->values();
        $groups = $records->groupBy('market')->sortKeys();
        $lastPage = max(1, (int) ceil($records->count() / self::PAGE_SIZE));
        $page = min($page, $lastPage);
        $pageRecords = $records->sortBy([['kickoff_at', 'desc'], ['id', 'desc']])->forPage($page, self::PAGE_SIZE)->values()
            ->map(fn (array $record): array => Arr::except($record, ['clv_comparison', 'brier_error']));

        return [
            'league' => $league, 'market_options' => $markets, 'stats' => $this->summarize($records),
            'by_market' => $groups->map(fn (Collection $group, string $market): array => ['key' => $market, ...$this->summarize($group)])->values()->all(),
            'by_type' => $this->breakdown($records, 'type', ['individual', 'parlay']),
            'by_origin' => $this->breakdown($records, 'origin', ['pregame', 'retrospective']),
            'trend' => $this->trend($records, $filters['period'], $timezone),
            'models' => $this->calibration($records, $filters['period'], $timezone),
            'records' => ['data' => $pageRecords->all(), 'total' => $records->count(), 'page' => $page, 'last_page' => $lastPage, 'per_page' => self::PAGE_SIZE],
        ];
    }

    private function breakdown(Collection $records, string $field, array $keys): array
    {
        return array_map(fn (string $key): array => ['key' => $key, ...$this->summarize($records->where($field, $key))], $keys);
    }

    private function byPeriod(Collection $records, string $period, string $timezone): Collection
    {
        return $records->groupBy(function (array $record) use ($period, $timezone): string {
            $date = CarbonImmutable::parse($record['kickoff_at'])->setTimezone($timezone);

            return match ($period) {
                'week' => $date->startOfWeek(CarbonImmutable::MONDAY)->toDateString(),
                'month' => $date->startOfMonth()->toDateString(),
                default => $date->toDateString(),
            };
        })->sortKeys();
    }

    private function trend(Collection $records, string $period, string $timezone): array
    {
        $profit = 0.0;
        $quoted = 0;
        $won = 0;
        $lost = 0;

        return $this->byPeriod($records, $period, $timezone)->map(function (Collection $group, string $date) use (&$profit, &$quoted, &$won, &$lost): array {
            $stats = $this->summarize($group);
            $profit += $group->sum('profit');
            $quoted += $stats['quoted'];
            $won += $stats['won'];
            $lost += $stats['lost'];

            return ['period' => $date, 'evaluated' => $stats['evaluated'], 'quoted' => $stats['quoted'], 'accuracy' => $stats['accuracy'], 'profit' => $stats['profit'],
                'cumulative_profit' => $quoted > 0 ? round($profit, 2) : null, 'cumulative_accuracy' => $won + $lost > 0 ? round($won / ($won + $lost) * 100, 1) : null];
        })->values()->all();
    }

    private function calibration(Collection $records, string $period, string $timezone): array
    {
        return $records->where('origin', 'pregame')->where('type', 'individual')->whereNotNull('model_version')->whereNotNull('probability')
            ->groupBy('model_version')->sortKeys()->map(function (Collection $group, string $version) use ($period, $timezone): array {
                $sample = $group->whereNotNull('brier_error');
                $bins = $sample->groupBy(fn (array $record): int => min(9, (int) floor($record['probability'] * 10)))->sortKeys()
                    ->map(fn (Collection $bin, int $index): array => [
                        'from' => $index * 10, 'to' => ($index + 1) * 10, 'count' => $bin->count(),
                        'expected' => round($bin->avg('probability') * 100, 2), 'observed' => round($bin->where('result', 'won')->count() / $bin->count() * 100, 2),
                    ])->values()->all();
                $accumulated = 0;
                $error = 0.0;
                $evolution = $this->byPeriod($sample, $period, $timezone)->map(function (Collection $rows, string $date) use (&$accumulated, &$error): array {
                    $accumulated += $rows->count();
                    $error += $rows->sum('brier_error');

                    return ['period' => $date, 'count' => $rows->count(), 'cumulative_count' => $accumulated,
                        'brier' => $accumulated >= self::MIN_CALIBRATION_SAMPLE ? round($error / $accumulated, 4) : null];
                })->values()->all();

                return ['version' => $version, 'published' => $group->count(), 'sample' => $sample->count(),
                    'brier' => $sample->count() >= self::MIN_CALIBRATION_SAMPLE ? round($sample->avg('brier_error'), 4) : null, 'bins' => $bins, 'evolution' => $evolution];
            })->values()->all();
    }
}
