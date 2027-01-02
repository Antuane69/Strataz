<?php

namespace App\Http\Controllers;

use App\Jobs\FinalizeNflGame;
use App\Jobs\ForceRefreshNflGameData;
use App\Jobs\PrepareNflGame;
use App\Jobs\RefreshViewedNflGameData;
use App\Models\FootballFixture;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\NflTeam;
use App\Services\FootballSettlementService;
use App\Services\MatchPickOutcome;
use App\Services\MatchSchedule;
use App\Services\NflDataService;
use App\Services\OddsHistoryService;
use App\Services\PickSettlementService;
use App\Services\PostMatchReviewService;
use App\Services\PublicMatchRefreshService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SportsController extends Controller
{
    public function index(Request $request, NflDataService $data, PickSettlementService $settlements, FootballSettlementService $footballSettlements): Response|RedirectResponse
    {
        $timezone = $this->timezone($request);
        $request->session()->put('pixelstats.timezone', $timezone);

        if ($request->query->has('timezone')) {
            return redirect()->route('home');
        }

        $today = now($timezone)->toDateString();
        $start = CarbonImmutable::parse($today, $timezone)->startOfDay();
        $end = $start->addDay();
        $fromUtc = $start->utc();
        $toUtc = $end->utc();
        $horizon = $end->addDays(7)->utc();
        for ($day = $fromUtc->startOfDay(); $day->lt($horizon); $day = $day->addDay()) {
            $data->syncDate($day->toDateString());
        }

        $matches = NflGame::with(['homeTeam', 'awayTeam', 'latestAnalysis'])
            ->where('kickoff_at', '>=', $fromUtc)->where('kickoff_at', '<', $toUtc)
            ->where(fn ($query) => $query->whereNull('finalized_at')->orWhereNotIn('status', ['FT', 'AOT']))
            ->orderBy('kickoff_at')->get()->map(fn (NflGame $game): array => $this->game($game))->all();

        $previousMatches = NflGame::with(['homeTeam', 'awayTeam', 'latestAnalysis.picks'])
            ->where('kickoff_at', '>=', $start->subDays(7)->utc())->where('kickoff_at', '<', $toUtc)
            ->whereNotNull('finalized_at')->whereIn('status', ['FT', 'AOT'])->orderByDesc('kickoff_at')
            ->get()->map(fn (NflGame $game): array => $this->game($game))->all();

        $upcoming = NflGame::with(['homeTeam', 'awayTeam', 'latestAnalysis'])
            ->where('kickoff_at', '>=', $toUtc)->where('kickoff_at', '<', $horizon)
            ->whereIn('status', ['NS', 'TBD'])->where('kickoff_at', '>', now())->orderBy('kickoff_at')
            ->get()->map(fn (NflGame $game): array => $this->game($game))->all();

        $latestCalendarUpdate = NflGame::where('kickoff_at', '>=', $fromUtc)
            ->where('kickoff_at', '<', $toUtc)->max('calendar_updated_at');

        $footballSummary = $this->footballSummary($timezone, $footballSettlements);

        return Inertia::render('welcome', [
            'matches' => $matches, 'previousMatches' => $previousMatches, 'upcoming' => $upcoming,
            'today' => $today, 'timezone' => $timezone,
            'performance' => $settlements->summary(),
            'calendarUpdatedAt' => $latestCalendarUpdate !== null
                ? CarbonImmutable::parse($latestCalendarUpdate, config('app.timezone'))->toIso8601String()
                : null,
            'footballSummary' => $footballSummary,
            'selectedSport' => $request->query('sport') === 'nfl' ? 'nfl' : 'both',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function footballSummary(string $timezone, FootballSettlementService $settlements): array
    {
        $today = now($timezone)->toDateString();
        $start = CarbonImmutable::parse($today, $timezone)->startOfDay();
        $end = $start->addDay();
        $tomorrowEnd = $end->addDay();
        $query = FootballFixture::with(['homeTeam', 'awayTeam', 'latestAnalysis'])
            ->where('league_id', config('pixelstats.football.league'));
        $matches = (clone $query)->where('kickoff_at', '>=', $start->utc())->where('kickoff_at', '<', $end->utc())
            ->where(fn ($filter) => $filter->whereNull('finalized_at')->orWhere('status', '!=', 'FT'))
            ->orderBy('kickoff_at')->get();
        $previous = (clone $query)->with('latestAnalysis.picks')->where('kickoff_at', '>=', $start->subDays(7)->utc())->where('kickoff_at', '<', $end->utc())
            ->whereNotNull('finalized_at')->where('status', 'FT')->orderByDesc('kickoff_at')->get();
        $upcoming = (clone $query)->where('kickoff_at', '>=', $end->utc())->where('kickoff_at', '<', $tomorrowEnd->utc())
            ->whereIn('status', ['NS', 'TBD'])->where('kickoff_at', '>', now())->orderBy('kickoff_at')->get();

        return [
            'matches' => $matches->map(fn (FootballFixture $fixture): array => $this->footballFixture($fixture))->all(),
            'previousMatches' => $previous->map(fn (FootballFixture $fixture): array => $this->footballFixture($fixture))->all(),
            'upcoming' => $upcoming->map(fn (FootballFixture $fixture): array => $this->footballFixture($fixture))->all(),
            'today' => $today,
            'timezone' => $timezone,
            'performance' => $settlements->summary(),
            'calendarUpdatedAt' => $matches->max('calendar_updated_at')?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function footballFixture(FootballFixture $fixture): array
    {
        $detail = $fixture->final_snapshot['detail'] ?? $fixture->detail;
        $team = fn ($team): array => ['id' => $team->external_id, 'name' => $team->name, 'logo' => $team->logo];

        return [
            'id' => $fixture->id, 'external_id' => $fixture->external_id,
            'home' => $team($fixture->homeTeam), 'away' => $team($fixture->awayTeam),
            'kickoff_at' => $fixture->kickoff_at->toIso8601String(), 'season' => $fixture->season, 'stage' => 'Premier League',
            'week' => $fixture->week, 'status' => $fixture->status, 'status_label' => $fixture->status_label,
            'venue' => $fixture->venue, 'city' => $fixture->city, 'scores' => $fixture->scores,
            'updated_at' => $fixture->calendar_updated_at->toIso8601String(),
            'moneyline' => collect(data_get($detail, 'odds.markets', []))->where('market', 'result_1x2')->values()->all(),
            'analysisAvailable' => $fixture->latestAnalysis !== null, 'pregame' => $fixture->isPregame(), 'autoRefresh' => $fixture->finalized_at === null,
            'archived' => $fixture->finalized_at !== null, 'finalSyncStatus' => $fixture->isFinal() ? $fixture->detail_status : null,
            'pickOutcome' => $fixture->finalized_at !== null && $fixture->status === 'FT'
                ? MatchPickOutcome::summarize($fixture->latestAnalysis?->picks) : null,
        ];
    }

    public function show(NflGame $game, NflDataService $data, PublicMatchRefreshService $refreshes): Response
    {
        $recentlyQueued = in_array($game->detail_status, ['queued', 'loading'], true) && $game->updated_at->gt(now()->subMinutes(10));
        if (! $recentlyQueued && $game->finalized_at === null && ! $game->isFinal()) {
            $data->syncDate($game->kickoff_at->utc()->toDateString());
        }
        $game->refresh();

        $recentlyQueued = in_array($game->detail_status, ['queued', 'loading'], true) && $game->updated_at->gt(now()->subMinutes(10));
        $needsInitialPreparation = $game->detail_requested_at === null || $game->detail_updated_at === null || $game->requiresDetailUpgrade();
        $viewRefreshDue = (! $game->isFinal() || $game->next_refresh_at !== null)
            && ($game->detail_updated_at === null || $game->detail_updated_at->lte(now()->subMinutes(config('pixelstats.detail_view_minutes'))));

        if ($game->finalized_at === null && $game->isFinal()) {
            if (! $recentlyQueued && ($game->final_sync_attempted_at === null || $game->final_sync_attempted_at->lte(now()->subMinutes(30)))) {
                $refreshes->queue($game, new FinalizeNflGame($game->id));
            }
        } elseif ($game->finalized_at === null && ! $recentlyQueued && $needsInitialPreparation) {
            $refreshes->queue($game, new PrepareNflGame($game->id));
        } elseif ($game->finalized_at === null && ! $recentlyQueued && ($game->requiresScoringSync() || $viewRefreshDue)) {
            $refreshes->queue($game, new RefreshViewedNflGameData($game->id));
        }

        $game->refresh()->load(['homeTeam', 'awayTeam', 'latestAnalysis.picks']);

        return Inertia::render('public/detalle/page', [
            'game' => $this->game($game), 'detail' => $data->publicDetail($game->final_snapshot['detail'] ?? $game->detail, $game->latestAnalysis?->picks->toArray() ?? [], $game->venue),
            'detailStatus' => $game->detail_status, 'detailUpdatedAt' => $game->detail_updated_at?->toIso8601String(),
            'analysis' => $game->latestAnalysis ? $this->analysis($game->latestAnalysis) : null,
            'postMatchReview' => app(PostMatchReviewService::class)->publicReview($game),
        ]);
    }

    public function forceRefresh(NflGame $game, PublicMatchRefreshService $refreshes): RedirectResponse
    {
        $job = $game->isFinal() ? new FinalizeNflGame($game->id) : new ForceRefreshNflGameData($game->id);
        $message = $refreshes->queue($game, $job, manual: true);
        if ($message !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => $message]);
        }

        return redirect()->route('public.detalle', $game);
    }

    private function team(NflTeam $team): array
    {
        return ['id' => $team->external_id, 'name' => $team->name, 'logo' => $team->logo];
    }

    private function game(NflGame $game): array
    {
        $snapshot = $game->final_snapshot;
        $detail = $snapshot['detail'] ?? $game->detail;

        return [
            'id' => $game->id, 'external_id' => $game->external_id,
            'home' => data_get($snapshot, 'game.teams.home') ?? $this->team($game->homeTeam), 'away' => data_get($snapshot, 'game.teams.away') ?? $this->team($game->awayTeam),
            'kickoff_at' => $game->kickoff_at->toIso8601String(), 'season' => $game->season, 'stage' => $game->stage,
            'week' => $game->week, 'status' => $game->status, 'status_label' => $game->status_label,
            'venue' => $game->venue, 'city' => $game->city, 'scores' => $snapshot !== null ? data_get($snapshot, 'game.scores') : $game->displayScores(),
            'updated_at' => $game->calendar_updated_at->toIso8601String(),
            'moneyline' => collect(data_get($detail, 'odds.markets', []))->where('market', 'moneyline')->values()->all(),
            'analysisAvailable' => $game->latestAnalysis !== null, 'pregame' => $game->isPregame(), 'autoRefresh' => $game->finalized_at === null,
            'archived' => $game->finalized_at !== null, 'finalSyncStatus' => $game->final_sync_status,
            'pickOutcome' => $game->finalized_at !== null && in_array($game->status, ['FT', 'AOT'], true)
                ? MatchPickOutcome::summarize($game->latestAnalysis?->picks) : null,
        ];
    }

    private function analysis(GameAnalysis $analysis): array
    {
        $history = app(OddsHistoryService::class);
        $reason = MatchSchedule::reviewReason($analysis->nflGame, MatchSchedule::originalKickoff($analysis));

        return [
            'id' => $analysis->id, 'generated_at' => $analysis->generated_at->toIso8601String(),
            'marketDataAvailable' => ! empty(data_get($analysis->input_snapshot, 'available_markets')),
            'pointModel' => data_get($analysis->input_snapshot, 'sports_data.point_model'),
            'content' => collect($analysis->content)->except(['research_warnings'])->all(), 'sources' => $analysis->sources,
            'picks' => $analysis->picks->map(fn (GamePick $pick): array => [...$this->pick($pick), 'result' => $reason === null ? $pick->result : 'unresolved', 'settlement_reason' => $reason, 'price_comparison' => $history->pickComparison($pick)])->all(),
        ];
    }

    private function pick(GamePick $pick): array
    {
        $approximateOdds = null;
        if ($pick->type === 'parlay' && count($pick->legs ?? []) >= 2 && collect($pick->legs)->every(fn ($leg): bool => is_numeric($leg['odds'] ?? null) && $leg['odds'] > 1)) {
            $approximateOdds = round(collect($pick->legs)->reduce(fn (float $product, array $leg): float => $product * $leg['odds'], 1.0), 2);
        }

        return [
            'id' => $pick->id, 'type' => $pick->type, 'market' => $pick->market, 'selection' => $pick->selection,
            'line' => $pick->line, 'odds' => $pick->odds, 'bookmaker' => $pick->bookmaker, 'legs' => $pick->legs,
            'approximate_odds' => $approximateOdds,
            'reasoning' => $pick->reasoning, 'risk' => $pick->risk, 'source_refs' => $pick->source_refs, 'result' => $pick->result,
        ];
    }
}
