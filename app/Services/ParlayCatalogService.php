<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\NflGame;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ParlayCatalogService
{
    public function __construct(private FootballGoalModel $goals, private FootballMarketService $football, private NflPlayerMarketService $players, private MarketEstimateService $marketEstimates, private OddsHistoryService $history) {}

    public function matches(): array
    {
        $base = fn ($query) => $query->whereIn('status', ['NS', 'TBD'])->whereNull('finalized_at')->where('kickoff_at', '>', now())->where('kickoff_at', '<=', now()->addDays(7));
        $nfl = $base(NflGame::query())->with('homeTeam:id,external_id,name,logo', 'awayTeam:id,external_id,name,logo')->orderBy('kickoff_at')->get(['id', 'kickoff_at', 'home_team_id', 'away_team_id', 'detail_updated_at']);
        $football = $base(FootballFixture::where('league_id', config('pixelstats.football.league')))->with('homeTeam:id,external_id,name,logo', 'awayTeam:id,external_id,name,logo')->orderBy('kickoff_at')->get(['id', 'kickoff_at', 'home_team_id', 'away_team_id', 'detail_updated_at']);

        return $nfl->concat($football)->map(fn ($match): array => $this->matchData($match))->sortBy('kickoff_at')->values()->all();
    }

    public function find(string $league, int $id, bool $lock = false): NflGame|FootballFixture|null
    {
        $query = match ($league) {
            'nfl' => NflGame::query(),
            'football' => FootballFixture::where('league_id', config('pixelstats.football.league')),
            default => null,
        };
        if ($query === null) {
            return null;
        }
        if ($lock) {
            $query->lockForUpdate();
        }
        $match = $query->with('homeTeam', 'awayTeam', 'latestAnalysis.picks')->find($id);

        return $match !== null && $match->finalized_at === null && $match->isPregame() ? $match : null;
    }

    public function matchData(NflGame|FootballFixture $match): array
    {
        return [
            'league' => OddsHistoryService::league($match), 'id' => $match->id, 'kickoff_at' => $match->kickoff_at->toIso8601String(),
            'home' => ['id' => $match->homeTeam->external_id, 'name' => $match->homeTeam->name, 'logo' => $this->localLogo($match->homeTeam->logo)],
            'away' => ['id' => $match->awayTeam->external_id, 'name' => $match->awayTeam->name, 'logo' => $this->localLogo($match->awayTeam->logo)],
            'updated_at' => $match->detail_updated_at?->toIso8601String(),
        ];
    }

    private function localLogo(?string $logo): ?string
    {
        return $logo !== null && str_starts_with($logo, '/') && ! str_starts_with($logo, '//') ? $logo : null;
    }

    public function catalog(NflGame|FootballFixture $match): array
    {
        $match->loadMissing('homeTeam', 'awayTeam', 'latestAnalysis.picks');
        $nfl = $match instanceof NflGame;
        $detail = $match->detail ?? [];
        $analysis = $match->latestAnalysis;
        $published = $analysis !== null && $analysis->generated_at->lt($match->kickoff_at) && data_get($analysis->content, 'mode') !== 'retrospective'
            && MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis)) === null;
        $recommended = $published ? $analysis->picks->where('type', 'individual')->mapWithKeys(fn ($pick): array => [OddsHistoryService::selectionKey([...$pick->only(['market', 'selection', 'line']), ...($pick->legs[0] ?? [])]) ?? '' => $pick->reasoning]) : collect();
        $model = $nfl ? (data_get($detail, 'point_model') ?? ($published ? data_get($analysis->input_snapshot, 'sports_data.point_model') : null)) : $this->footballModel($match, $published ? ($analysis->input_snapshot ?? []) : []);
        if (! $this->validModel($model, $match)) {
            $model = null;
        }
        $rows = MatchSchedule::detailOddsCurrent($match, $detail, $analysis) ? [...data_get($detail, 'odds.markets', []), ...($nfl ? data_get($detail, 'odds.player', []) : [])] : [];
        if ($rows === [] && $published) {
            $rows = data_get($analysis->input_snapshot, 'available_markets', []);
        }
        $saved = collect($rows)->keyBy(fn (array $quote): string => OddsHistoryService::selectionKey($quote) ?? '');
        $capture = $this->history->captures($match)->where('origin', 'provider')->where('offer_count', '>', 0)->where('received_at', '<=', now()->utc())->latest('received_at')->latest('id')->first();
        $latestSaved = collect($rows)->map(fn (array $quote): ?CarbonImmutable => $this->date($quote['observed_at'] ?? null))->filter()->max();
        $latestCapture = $this->date($capture?->last_source_at);
        if ($latestCapture !== null && ($latestSaved === null || $latestCapture->gt($latestSaved))) {
            $rows = DB::table('odds_observations')->where('capture_id', $capture->id)->get(['market', 'selection', 'line', 'team_side', 'player_name', 'player_id', 'odds', 'bookmaker', 'observed_at'])
                ->map(fn ($row): array => array_filter((array) $row, fn ($value): bool => $value !== null))->all();
        }
        $quotes = [];
        foreach ($rows as $quote) {
            $key = OddsHistoryService::selectionKey($quote);
            $observed = $this->date($quote['observed_at'] ?? null);
            if ($key === null || ! $this->supported($quote, $nfl) || ! is_numeric($quote['odds'] ?? null) || $quote['odds'] <= 1 || $quote['odds'] > 999999.99
                || $observed === null || $observed->gt(now()) || $observed->gte($match->kickoff_at) || $observed->lt(now()->subDays(7)) || ! filled($quote['bookmaker'] ?? null)) {
                continue;
            }
            $estimate = $nfl ? ($quote['estimate'] ?? data_get($saved->get($key), 'estimate') ?? $this->nflEstimate($quote, $model)) : $this->goals->quoteEstimate($quote, $model, expandTotals: true);
            $estimate = $this->estimate($estimate, (float) $quote['odds']);
            $marketProbability = data_get($quote, 'market_estimate.probability');
            $entry = [
                ...Arr::only($quote, ['market', 'selection', 'line', 'player_name', 'player_id', 'team_side']),
                'line' => isset($quote['line']) ? (float) $quote['line'] : null, 'selection_id' => $key,
                'odds' => (float) $quote['odds'], 'bookmaker' => $quote['bookmaker'], 'observed_at' => $observed->toIso8601String(),
                'stale' => $observed->lt(now()->subHours($nfl ? 6 : 3)), 'estimate' => $estimate,
                'market_probability' => is_numeric($marketProbability) && $marketProbability >= 0 && $marketProbability <= 1 ? (float) $marketProbability : null,
                'recommended' => $recommended->has($key), 'reasoning' => $recommended->get($key),
            ];
            if (! isset($quotes[$key]) || $entry['observed_at'] > $quotes[$key]['observed_at'] || ($entry['observed_at'] === $quotes[$key]['observed_at'] && $entry['odds'] > $quotes[$key]['odds'])) {
                $quotes[$key] = $entry;
            }
        }
        $quotes = collect($quotes)->sortBy([['recommended', 'desc'], ['market', 'asc'], ['odds', 'asc']])->values()->all();

        return ['match' => $this->matchData($match), 'quotes' => $quotes, 'model' => $model, 'analysis' => $published ? [
            'headline' => data_get($analysis->content, 'headline'), 'generated_at' => $analysis->generated_at->toIso8601String(),
        ] : null];
    }

    private function nflEstimate(array $quote, ?array $model): ?array
    {
        if ($model === null || ! in_array($quote['market'], ['moneyline', 'spread', 'total'], true) || ! is_numeric($model['home_mean'] ?? null) || ! is_numeric($model['away_mean'] ?? null)) {
            return null;
        }
        $deviation = $model[$quote['market'] === 'total' ? 'total_deviation' : 'margin_deviation'] ?? $model['deviation'] ?? null;
        if (! is_numeric($deviation) || $deviation <= 0 || ! isset($model['sample_home'], $model['sample_away'])) {
            return null;
        }

        return $this->marketEstimates->estimate($quote, $model);
    }

    private function footballModel(FootballFixture $match, array $snapshot): ?array
    {
        $saved = $snapshot['goal_model'] ?? null;
        $original = $this->date($snapshot['kickoff_at'] ?? null);
        if ($original?->eq($match->kickoff_at) && $this->validModel($saved, $match)) {
            return $saved;
        }
        $key = config('pixelstats.cache_namespace').':parlay:football-model:'.$match->id.':'.$match->kickoff_at->timestamp;

        return Cache::remember($key, now()->addMinutes(5), fn (): ?array => $this->goals->predict($match, now()->toImmutable()));
    }

    private function validModel(mixed $model, NflGame|FootballFixture $match): bool
    {
        if (! is_array($model) || ! filled($model['version'] ?? null)) {
            return false;
        }
        $asOf = $this->date($model['as_of'] ?? null);
        if ($asOf === null || $asOf->gt(now()) || $asOf->gte($match->kickoff_at)) {
            return false;
        }
        $lastResult = $this->date($model['latest_result_at'] ?? null);

        return $lastResult === null || $lastResult->lt($asOf);
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || blank($value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Exception) {
            return null;
        }
    }

    private function supported(array $quote, bool $nfl): bool
    {
        $market = $quote['market'] ?? '';
        $side = $quote['selection'] ?? '';
        $line = $quote['line'] ?? null;
        if ($nfl) {
            return match ($market) {
                'moneyline' => in_array($side, ['home', 'away'], true) && $line === null,
                'spread' => in_array($side, ['home', 'away'], true) && is_numeric($line),
                'total' => in_array($side, ['over', 'under'], true) && is_numeric($line),
                default => $this->players->supports($quote),
            };
        }
        if ($this->football->family($market) === null) {
            return false;
        }
        if (str_ends_with($market, '_1x2') || $market === 'both_score') {
            return $line === null && in_array($side, $market === 'both_score' ? ['yes', 'no'] : ['home', 'away', 'draw'], true);
        }

        return is_numeric($line) && $line >= 0 && abs($line * 2 - round($line * 2)) < 0.00001 && in_array($side, ['over', 'under', 'at_least'], true);
    }

    private function estimate(mixed $estimate, float $odds): ?array
    {
        if (! is_array($estimate) || ! is_numeric($estimate['win_probability'] ?? null) || ! is_numeric($estimate['push_probability'] ?? null) || ! filled($estimate['version'] ?? null)) {
            return null;
        }
        $win = (float) $estimate['win_probability'];
        $push = (float) $estimate['push_probability'];
        if ($win < 0 || $push < 0 || $win > 1 || $push > 1 || $win + $push > 1.00001) {
            return null;
        }
        $push = min($push, 1 - $win);

        return [...Arr::only($estimate, ['version', 'sample_home', 'sample_away', 'sample_player', 'calibrated', 'conditional_on_playing', 'projection']),
            'win_probability' => $win, 'push_probability' => $push, 'loss_probability' => max(0, 1 - $win - $push),
            'conditional_win_probability' => $push < 1 ? $win / (1 - $push) : null, 'expected_return' => $win * $odds + $push - 1];
    }

    public function resolve(array $refs, bool $lock = false): array
    {
        $groups = collect($refs)->groupBy(fn (array $ref): string => $ref['league'].'|'.$ref['match_id'])->sortKeys();
        $catalogs = [];
        foreach ($groups as $key => $group) {
            $ref = $group->first();
            $match = $this->find($ref['league'], (int) $ref['match_id'], $lock);
            if ($match === null) {
                throw ValidationException::withMessages(['legs' => 'Un encuentro dejó de estar disponible antes del inicio. Actualiza la selección.']);
            }
            $catalogs[$key] = ['game' => $match, ...$this->catalog($match)];
        }
        $legs = [];
        foreach ($refs as $ref) {
            $catalog = $catalogs[$ref['league'].'|'.$ref['match_id']];
            $quote = collect($catalog['quotes'])->firstWhere('selection_id', $ref['selection_id']);
            if ($quote === null) {
                throw ValidationException::withMessages(['legs' => 'Una línea ya no está disponible en el registro de cuotas. Selecciona una oferta vigente.']);
            }
            $legs[] = [...$ref, ...$quote, 'match' => $catalog['match']];
        }

        return ['legs' => $legs, 'catalogs' => $catalogs];
    }
}
