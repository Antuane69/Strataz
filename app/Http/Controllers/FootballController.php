<?php

namespace App\Http\Controllers;

use App\Jobs\PrepareFootballFixture;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Services\FootballDataService;
use App\Services\FootballRecommendationReviewService;
use App\Services\FootballSettlementService;
use App\Services\MatchPickOutcome;
use App\Services\MatchSchedule;
use App\Services\OddsHistoryService;
use App\Services\PostMatchReviewService;
use App\Services\PublicMatchRefreshService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FootballController extends Controller
{
    public function index(Request $request, FootballDataService $data, FootballSettlementService $settlements): Response|RedirectResponse
    {
        $timezone = $this->timezone($request);
        $request->session()->put('pixelstats.timezone', $timezone);
        if ($request->query->has('timezone')) {
            return redirect()->route('football.index');
        }

        foreach ([-1, 0, 1] as $offset) {
            $data->syncDate(now('UTC')->addDays($offset)->toDateString());
        }

        $today = now($timezone)->toDateString();
        $start = CarbonImmutable::parse($today, $timezone)->startOfDay();
        $end = $start->addDay();
        $tomorrowEnd = $end->addDay();
        $query = FootballFixture::with(['homeTeam', 'awayTeam', 'latestAnalysis'])->where('league_id', config('pixelstats.football.league'));
        $matches = (clone $query)->where('kickoff_at', '>=', $start->utc())->where('kickoff_at', '<', $end->utc())
            ->where(fn ($filter) => $filter->whereNull('finalized_at')->orWhere('status', '!=', 'FT'))
            ->orderBy('kickoff_at')->get();
        $previous = (clone $query)->with('latestAnalysis.picks')->where('kickoff_at', '>=', $start->subDays(7)->utc())->where('kickoff_at', '<', $end->utc())
            ->whereNotNull('finalized_at')->where('status', 'FT')->orderByDesc('kickoff_at')->get();
        $upcoming = (clone $query)->where('kickoff_at', '>=', $end->utc())->where('kickoff_at', '<', $tomorrowEnd->utc())
            ->whereIn('status', ['NS', 'TBD'])->where('kickoff_at', '>', now())->orderBy('kickoff_at')->get();

        return Inertia::render('public/futbol/page', [
            'matches' => $matches->map(fn (FootballFixture $fixture) => $this->fixture($fixture)),
            'previousMatches' => $previous->map(fn (FootballFixture $fixture) => $this->fixture($fixture)),
            'upcoming' => $upcoming->map(fn (FootballFixture $fixture) => $this->fixture($fixture)),
            'today' => $today, 'timezone' => $timezone, 'performance' => $settlements->summary(),
            'calendarUpdatedAt' => $matches->max('calendar_updated_at')?->toIso8601String(),
        ]);
    }

    public function show(FootballFixture $fixture, PublicMatchRefreshService $refreshes): Response
    {
        abort_unless($fixture->league_id === (int) config('pixelstats.football.league'), 404);
        $recentlyQueued = in_array($fixture->detail_status, ['queued', 'loading'], true) && $fixture->updated_at->gt(now()->subMinutes(10));
        if ($fixture->finalized_at === null && ! $recentlyQueued
            && ($fixture->detail_requested_at === null || $fixture->next_refresh_at === null || $fixture->next_refresh_at->lte(now()))) {
            $refreshes->queue($fixture, new PrepareFootballFixture($fixture->id));
        }
        $fixture->refresh()->load(['homeTeam', 'awayTeam', 'latestAnalysis.picks']);
        $detail = $fixture->final_snapshot['detail'] ?? $fixture->detail;
        if ($detail !== null) {
            unset($detail['warnings']);
        }

        return Inertia::render('public/futbol/detalle', [
            'game' => $this->fixture($fixture), 'detail' => $detail,
            'detailStatus' => $fixture->detail_status, 'detailUpdatedAt' => $fixture->detail_updated_at?->toIso8601String(),
            'analysis' => $fixture->latestAnalysis ? $this->analysis($fixture->latestAnalysis, $fixture) : null,
            'postMatchReview' => app(PostMatchReviewService::class)->publicReview($fixture),
        ]);
    }

    public function refresh(FootballFixture $fixture, PublicMatchRefreshService $refreshes): RedirectResponse
    {
        abort_unless($fixture->league_id === (int) config('pixelstats.football.league'), 404);
        $message = $refreshes->queue($fixture, new PrepareFootballFixture($fixture->id, true), manual: true);
        if ($message !== null) {
            Inertia::flash('toast', ['type' => 'info', 'message' => $message]);
        }

        return redirect()->route('football.show', $fixture);
    }

    private function fixture(FootballFixture $fixture): array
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

    private function analysis(FootballAnalysis $analysis, FootballFixture $fixture): array
    {
        $history = app(OddsHistoryService::class);
        $review = app(FootballRecommendationReviewService::class)->review($fixture, $analysis);
        $reason = MatchSchedule::reviewReason($fixture, MatchSchedule::originalKickoff($analysis));

        return [
            'id' => $analysis->id, 'generated_at' => $analysis->generated_at->toIso8601String(), 'content' => $analysis->content,
            'marketDataAvailable' => ! empty(data_get($analysis->input_snapshot, 'available_markets')),
            'goalModel' => data_get($analysis->input_snapshot, 'goal_model'),
            'sources' => $analysis->sources, 'picks' => $analysis->picks->map(fn (FootballPick $pick): array => [
                ...$pick->only(['id', 'type', 'market', 'selection', 'line', 'odds', 'bookmaker', 'legs', 'reasoning', 'risk', 'source_refs', 'result']),
                'approximate_odds' => null,
                'result' => $reason === null ? $pick->result : 'unresolved',
                'price_comparison' => $history->pickComparison($pick),
                'settlement_reason' => $reason,
                'recommendation_review' => $review['picks'][$pick->id] ?? null,
            ])->all(),
        ];
    }
}
