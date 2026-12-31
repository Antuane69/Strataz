<?php

namespace App\Http\Controllers;

use App\Jobs\FinalizeNflGame;
use App\Jobs\ForceRefreshNflGameData;
use App\Jobs\PrepareNflGame;
use App\Jobs\RefreshViewedNflGameData;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\NflTeam;
use App\Services\MatchPickOutcome;
use App\Services\NflDataService;
use App\Services\OddsHistoryService;
use App\Services\PickSettlementService;
use App\Services\PostMatchReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SportsController extends Controller
{
    public function index(Request $request, NflDataService $data, PickSettlementService $settlements): Response|RedirectResponse
    {
        $timezone = $this->timezone($request);
        $request->session()->put('strataz.timezone', $timezone);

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

        return Inertia::render('welcome', [
            'matches' => $matches, 'previousMatches' => $previousMatches, 'upcoming' => $upcoming,
            'today' => $today, 'timezone' => $timezone,
            'performance' => $settlements->summary(),
            'calendarUpdatedAt' => NflGame::where('kickoff_at', '>=', $fromUtc)->where('kickoff_at', '<', $toUtc)->latest('calendar_updated_at')->first()?->calendar_updated_at->toIso8601String(),
        ]);
    }

    public function show(NflGame $game, NflDataService $data): Response
    {
        $recentlyQueued = in_array($game->detail_status, ['queued', 'loading'], true) && $game->updated_at->gt(now()->subMinutes(10));
        if (! $recentlyQueued && $game->finalized_at === null && ! $game->isFinal()) {
            $data->syncDate($game->kickoff_at->utc()->toDateString());
        }
        $game->refresh();

        $recentlyQueued = in_array($game->detail_status, ['queued', 'loading'], true) && $game->updated_at->gt(now()->subMinutes(10));
        $needsInitialPreparation = $game->detail_requested_at === null || $game->detail_updated_at === null || $game->requiresDetailUpgrade();
        $viewRefreshDue = (! $game->isFinal() || $game->next_refresh_at !== null)
            && ($game->detail_updated_at === null || $game->detail_updated_at->lte(now()->subMinutes(config('strataz.detail_view_minutes'))));

        if ($game->finalized_at === null && $game->isFinal()) {
            if (! $recentlyQueued && ($game->final_sync_attempted_at === null || $game->final_sync_attempted_at->lte(now()->subMinutes(30)))) {
                $game->update(['detail_status' => 'queued']);
                FinalizeNflGame::dispatch($game->id);
            }
        } elseif ($game->finalized_at === null && ! $recentlyQueued && $needsInitialPreparation) {
            $game->update(['detail_requested_at' => $game->detail_requested_at ?? now(), 'detail_status' => 'queued']);
            PrepareNflGame::dispatch($game->id);
        } elseif ($game->finalized_at === null && ! $recentlyQueued && ($game->requiresScoringSync() || $viewRefreshDue)) {
            $game->update(['detail_requested_at' => now(), 'detail_status' => 'queued']);
            RefreshViewedNflGameData::dispatch($game->id);
        }

        $game->refresh()->load(['homeTeam', 'awayTeam', 'latestAnalysis.picks']);

        return Inertia::render('public/detalle/page', [
            'game' => $this->game($game), 'detail' => $data->publicDetail($game->final_snapshot['detail'] ?? $game->detail, $game->latestAnalysis?->picks->toArray() ?? [], $game->venue),
            'detailStatus' => $game->detail_status, 'detailUpdatedAt' => $game->detail_updated_at?->toIso8601String(),
            'analysis' => $game->latestAnalysis ? $this->analysis($game->latestAnalysis) : null,
            'postMatchReview' => app(PostMatchReviewService::class)->publicReview($game),
        ]);
    }

    public function forceRefresh(NflGame $game): RedirectResponse
    {
        if ($game->finalized_at === null) {
            $game->update(['detail_requested_at' => now(), 'detail_status' => 'queued']);
            if ($game->isFinal()) {
                FinalizeNflGame::dispatch($game->id);
            } else {
                ForceRefreshNflGameData::dispatch($game->id);
            }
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

        return [
            'id' => $analysis->id, 'generated_at' => $analysis->generated_at->toIso8601String(),
            'marketDataAvailable' => ! empty(data_get($analysis->input_snapshot, 'available_markets')),
            'pointModel' => data_get($analysis->input_snapshot, 'sports_data.point_model'),
            'content' => collect($analysis->content)->except(['research_warnings'])->all(), 'sources' => $analysis->sources,
            'picks' => $analysis->picks->map(fn (GamePick $pick): array => [...$this->pick($pick), 'price_comparison' => $history->pickComparison($pick)])->all(),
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
