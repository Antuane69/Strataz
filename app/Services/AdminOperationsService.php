<?php

namespace App\Services;

use App\Jobs\CaptureMatchOdds;
use App\Jobs\CorrectArchivedMatch;
use App\Jobs\FinalizeNflGame;
use App\Jobs\ForceRefreshNflGameData;
use App\Jobs\PrepareArchivedAnalysis;
use App\Jobs\PrepareFootballFixture;
use App\Jobs\PrepareNflGame;
use App\Jobs\ReconcileArchivedMatch;
use App\Jobs\ReconcilePendingPortfolioBets;
use App\Jobs\RecoverCustomParlayMarketData;
use App\Jobs\RefreshViewedNflGameData;
use App\Jobs\SyncAdminCalendar;
use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Throwable;

class AdminOperationsService
{
    private const PENDING_RESULTS = ['pending', 'unresolved', 'retrospective'];

    private const PROVIDER_LABELS = [
        'sports' => 'API-Sports NFL', 'football' => 'API-Football', 'gemini' => 'Gemini',
        'tavily' => 'Tavily', 'weather' => 'Open-Meteo', 'nflverse' => 'nflverse',
    ];

    private const JOB_LABELS = [
        CaptureMatchOdds::class => 'Capturar historial de cuotas',
        PrepareNflGame::class => 'Preparar partido NFL',
        ForceRefreshNflGameData::class => 'Actualizar datos NFL',
        RefreshViewedNflGameData::class => 'Actualizar vista NFL',
        FinalizeNflGame::class => 'Cerrar partido NFL',
        PrepareFootballFixture::class => 'Preparar partido Premier League',
        PrepareArchivedAnalysis::class => 'Preparar análisis retrospectivo',
        SyncAdminCalendar::class => 'Sincronizar calendario',
        ReconcileArchivedMatch::class => 'Revisar liquidaciones del partido',
        CorrectArchivedMatch::class => 'Comprobar corrección oficial del archivo',
        RecoverCustomParlayMarketData::class => 'Recuperar estadísticas de parlays',
        ReconcilePendingPortfolioBets::class => 'Liquidar portafolios pendientes',
    ];

    public function __construct(private ProviderClient $providers, private PlatformMonitor $monitor) {}

    public function overview(): array
    {
        return [
            'nfl' => $this->sportSummary('nfl'), 'football' => $this->sportSummary('football'),
            'portfolio_pending' => PersonalBet::where('status', 'pending')
                ->where(fn ($query) => $query->whereNotNull('nfl_pick_id')->orWhereNotNull('football_pick_id')->orWhereNotNull('custom_parlay_snapshot'))->count(),
            'analyses_today' => GameAnalysis::where('generated_at', '>=', now('UTC')->startOfDay())->count()
                + FootballAnalysis::where('generated_at', '>=', now('UTC')->startOfDay())->count(),
            'analyses_failed_today' => DB::table('platform_operation_events')->where('category', 'analysis')->where('status', 'error')
                ->where('occurred_at', '>=', now('UTC')->startOfDay())->count(),
        ];
    }

    private function sportSummary(string $sport): array
    {
        $matches = $this->matchesQuery($sport);
        $calendarRun = DB::table('platform_operation_events')->where('category', 'calendar')->where('source', $sport)->latest('occurred_at')->latest('id')->first();
        $pending = $sport === 'nfl'
            ? GamePick::whereIn('result', self::PENDING_RESULTS)->whereHas('gameAnalysis.nflGame', fn ($q) => $q->whereNotNull('finalized_at'))->count()
            : FootballPick::whereIn('result', self::PENDING_RESULTS)->whereHas('footballAnalysis.footballFixture', fn ($q) => $q->whereNotNull('finalized_at')->where('league_id', config('pixelstats.football.league')))->count();

        return [
            'total' => (clone $matches)->count(),
            'pending_analysis' => $this->filter(clone $matches, $sport, 'pending-analysis')->count(),
            'issues' => $this->filter(clone $matches, $sport, 'issues')->count(),
            'closing' => $this->filter(clone $matches, $sport, 'closing')->count(),
            'archived' => $this->filter(clone $matches, $sport, 'archived')->count(),
            'pending_settlement' => $pending,
            'calendar_updated_at' => $this->iso((clone $matches)->max('calendar_updated_at')),
            'detail_updated_at' => $this->iso((clone $matches)->max('detail_updated_at')),
            'calendar_run' => $calendarRun ? ['status' => $calendarRun->status, 'occurred_at' => $this->iso($calendarRun->occurred_at), 'message' => $calendarRun->message] : null,
        ];
    }

    private function matchesQuery(string $sport): Builder
    {
        return $sport === 'nfl' ? NflGame::query() : FootballFixture::where('league_id', config('pixelstats.football.league'));
    }

    private function filter(Builder $query, string $sport, string $state): Builder
    {
        $finalStatuses = $sport === 'nfl' ? ['FT', 'AOT', 'CANC', 'ABD'] : ['FT', 'CANC'];

        return match ($state) {
            'pending-analysis' => $query->whereDoesntHave('analyses')->where(fn ($matches) => $matches
                ->where(fn ($upcoming) => $upcoming->whereNull('finalized_at')->whereIn('status', ['NS', 'TBD'])->where('kickoff_at', '>', now()))
                ->orWhere(fn ($finished) => $finished->whereIn('status', $sport === 'nfl' ? ['FT', 'AOT'] : ['FT']))),
            'issues' => $query->whereNull('finalized_at')->whereIn('detail_status', ['partial', 'error']),
            'queued' => $query->whereNull('finalized_at')->whereIn('detail_status', ['queued', 'loading']),
            'closing' => $query->whereNull('finalized_at')->where(function ($query) use ($sport, $finalStatuses): void {
                $query->whereIn('status', $finalStatuses)->orWhere(function ($overdue) use ($sport): void {
                    $overdue->where('kickoff_at', '<=', now()->subHours($sport === 'nfl' ? 8 : 3))
                        ->whereNotIn('status', ['PST', 'POST', 'AWD', 'WO']);
                });
            }),
            'archived' => $query->whereNotNull('finalized_at'),
            'unresolved' => $query->whereNotNull('finalized_at')->whereHas('analyses.picks', fn ($picks) => $picks->whereIn('result', self::PENDING_RESULTS)),
            default => $query,
        };
    }

    public function matches(string $sport, string $state, string $search): array
    {
        $foreignKey = $sport === 'nfl' ? 'nfl_game_id' : 'football_fixture_id';
        $table = $sport === 'nfl' ? 'game_analyses' : 'football_analyses';
        $query = $this->filter($this->matchesQuery($sport), $sport, $state)
            ->with(['homeTeam:id,name,logo', 'awayTeam:id,name,logo', 'latestAnalysis' => fn ($analysis) => $analysis
                ->select([$table.'.id', $table.'.'.$foreignKey, $table.'.model', $table.'.generated_at'])->withCount('picks')])
            ->withExists(['analyses as has_unresolved_picks' => fn ($analysis) => $analysis->whereHas('picks', fn ($picks) => $picks->whereIn('result', self::PENDING_RESULTS))]);
        $query->addSelect(['archive_version' => DB::table('match_archive_corrections')->selectRaw('MAX(version)')->where('league', $sport)
            ->whereColumn('match_id', $sport === 'nfl' ? 'nfl_games.id' : 'football_fixtures.id')]);
        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->whereHas('homeTeam', fn ($team) => $team->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('awayTeam', fn ($team) => $team->where('name', 'like', '%'.$search.'%'));
                if (ctype_digit($search)) {
                    $query->orWhere('external_id', (int) $search);
                }
            });
        }

        $page = $query->orderByDesc('kickoff_at')->orderByDesc('id')->paginate(15)->withQueryString();
        $corrections = DB::table('match_archive_corrections')->where('league', $sport)->whereIn('match_id', $page->getCollection()->pluck('id'))
            ->orderByDesc('version')->get()->groupBy('match_id');
        $page->through(function (NflGame|FootballFixture $game) use ($sport, $corrections): array {
            $warnings = collect(data_get($game->detail, 'warnings', []))->filter(fn ($value): bool => is_string($value))
                ->map(fn (string $value, $key): array => ['field' => (string) $key, 'message' => Str::limit($value, 200)])->values()->take(10)->all();
            $queued = $this->recentlyQueued($game);
            $archived = $game->finalized_at !== null;

            return [
                'id' => $game->id, 'external_id' => $game->external_id, 'sport' => $sport,
                'home' => $game->homeTeam, 'away' => $game->awayTeam, 'kickoff_at' => $game->kickoff_at->toIso8601String(),
                'status' => $game->status, 'status_label' => $game->status_label, 'detail_status' => $game->detail_status,
                'final_sync_status' => $game instanceof NflGame ? $game->final_sync_status : null,
                'calendar_updated_at' => $game->calendar_updated_at?->toIso8601String(),
                'detail_updated_at' => $game->detail_updated_at?->toIso8601String(),
                'finalized_at' => $game->finalized_at?->toIso8601String(),
                'archive_version' => $archived && $game->final_snapshot !== null ? (int) ($game->archive_version ?? 1) : null,
                'archive_corrections' => $corrections->get($game->id, collect())->map(fn ($entry): array => [
                    'version' => $entry->version, 'confirmed_at' => $this->iso($entry->confirmed_at),
                    'before' => $this->archiveScore(json_decode($entry->previous_snapshot, true), $sport),
                    'after' => $this->archiveScore(json_decode($entry->corrected_snapshot, true), $sport),
                ])->values()->all(),
                'next_refresh_at' => $game->next_refresh_at?->toIso8601String(),
                'analysis_at' => $game->latestAnalysis?->generated_at?->toIso8601String(),
                'picks' => $game->latestAnalysis?->picks_count ?? 0,
                'unresolved' => (bool) $game->has_unresolved_picks, 'warnings' => $warnings,
                'retry_kind' => $archived ? ($game->isFinal() && $game->final_snapshot !== null ? ($game->latestAnalysis === null && in_array($game->status, ['FT', 'AOT'], true) ? 'analysis' : 'settlement') : null)
                    : ($queued || ($game instanceof NflGame && $game->isFinal() && $game->kickoff_at->isFuture()) ? null : ($game->isFinal() || $game->kickoff_at->lte(now()->subHours($sport === 'nfl' ? 8 : 3)) ? 'close' : 'refresh')),
                'url' => $sport === 'nfl' ? route('public.detalle', $game) : route('football.show', $game),
            ];
        });

        return ['data' => $page->items(), 'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage()];
    }

    private function archiveScore(array $snapshot, string $sport): array
    {
        $path = $sport === 'nfl' ? 'game.scores' : 'fixture.score.fulltime';

        return [
            'home' => data_get($snapshot, $path.($sport === 'nfl' ? '.home.total' : '.home')),
            'away' => data_get($snapshot, $path.($sport === 'nfl' ? '.away.total' : '.away')),
            'status' => data_get($snapshot, $sport === 'nfl' ? 'game.game.status.short' : 'fixture.fixture.status.short'),
        ];
    }

    public function integrations(): array
    {
        return collect(self::PROVIDER_LABELS)->map(function (string $label, string $source): array {
            $quota = $this->providers->quotaSnapshot($source);
            $events = DB::table('platform_operation_events')->where('category', 'provider')->where('source', $source);
            $latest = (clone $events)->latest('occurred_at')->latest('id')->first();
            $lastSuccess = (clone $events)->where('status', 'success')->max('occurred_at');
            $lastError = (clone $events)->where('status', '!=', 'success')->latest('occurred_at')->latest('id')->first();
            $today = (clone $events)->where('occurred_at', '>=', now('UTC')->subDay());
            $historical = $lastSuccess === null ? $this->historicalSuccess($source) : null;
            if ($lastSuccess === null) {
                $lastSuccess = $historical;
            }
            $status = match (true) {
                ! $quota['configured'] => 'unconfigured',
                $quota['remaining'] !== null && $quota['remaining'] <= 0 => 'limited',
                $latest !== null => $latest->status,
                $lastSuccess !== null => 'success',
                default => 'unknown',
            };

            return [
                ...$quota, 'label' => $label, 'status' => $status,
                'last_success' => $this->iso($lastSuccess),
                'historical_success' => $historical !== null,
                'last_attempt' => $this->iso($latest->occurred_at ?? $lastSuccess),
                'last_error' => $lastError?->message, 'last_error_at' => $this->iso($lastError?->occurred_at),
                'duration_ms' => $latest?->duration_ms,
                'events_24h' => (clone $today)->count(),
                'errors_24h' => (clone $today)->where('status', '!=', 'success')->count(),
            ];
        })->values()->all();
    }

    private function historicalSuccess(string $source): mixed
    {
        if ($source === 'sports') {
            return NflGame::max('calendar_updated_at');
        }
        if ($source === 'football') {
            return FootballFixture::where('league_id', config('pixelstats.football.league'))->max('calendar_updated_at');
        }
        if ($source === 'nflverse') {
            return DB::table('nfl_model_games')->max('imported_at');
        }
        if ($source === 'gemini') {
            return max(GameAnalysis::where('model', 'like', 'gemini%')->max('generated_at'), FootballAnalysis::where('model', 'like', 'gemini%')->max('generated_at'));
        }
        if ($source === 'weather') {
            return NflGame::whereNotNull('detail')->latest('detail_updated_at')->limit(50)->get(['detail'])
                ->map(fn (NflGame $game) => data_get($game->detail, 'weather.forecast.observed_at'))->filter()->max();
        }
        if ($source === 'tavily') {
            $nfl = GameAnalysis::latest('generated_at')->limit(30)->get(['sources']);
            $football = FootballAnalysis::latest('generated_at')->limit(30)->get(['sources']);

            return $nfl->concat($football)->flatMap(fn ($analysis): array => $analysis->sources ?? [])
                ->filter(fn (array $entry): bool => str_starts_with((string) ($entry['id'] ?? ''), 'web-'))
                ->pluck('consulted_at')->filter()->max();
        }

        return null;
    }

    public function analyses(): array
    {
        $nfl = GameAnalysis::with(['nflGame.homeTeam:id,name', 'nflGame.awayTeam:id,name'])->withCount('picks')->latest('generated_at')->limit(15)->get()
            ->map(fn (GameAnalysis $analysis): array => $this->analysisRow($analysis, $analysis->nflGame, 'nfl'));
        $football = FootballAnalysis::with(['footballFixture.homeTeam:id,name', 'footballFixture.awayTeam:id,name'])->withCount('picks')
            ->whereHas('footballFixture', fn ($fixture) => $fixture->where('league_id', config('pixelstats.football.league')))
            ->latest('generated_at')->limit(15)->get()->map(fn (FootballAnalysis $analysis): array => $this->analysisRow($analysis, $analysis->footballFixture, 'football'));

        return $nfl->concat($football)->sortByDesc('generated_at')->take(15)->values()->all();
    }

    public function analysisFailures(): array
    {
        return DB::table('platform_operation_events')->where('category', 'analysis')->where('status', 'error')
            ->latest('occurred_at')->latest('id')->limit(20)->get(['id', 'source', 'match_id', 'message', 'duration_ms', 'occurred_at'])
            ->map(fn ($event): array => [...(array) $event, 'occurred_at' => $this->iso($event->occurred_at)])->all();
    }

    private function analysisRow(GameAnalysis|FootballAnalysis $analysis, NflGame|FootballFixture $match, string $sport): array
    {
        return [
            'id' => $analysis->id, 'match_id' => $match->id, 'sport' => $sport, 'match' => $match->homeTeam->name.' – '.$match->awayTeam->name,
            'model' => $analysis->model, 'picks' => $analysis->picks_count, 'mode' => data_get($analysis->content, 'mode', 'pregame'),
            'generated_at' => $analysis->generated_at->toIso8601String(),
            'url' => $sport === 'nfl' ? route('public.detalle', $match) : route('football.show', $match),
        ];
    }

    public function events(): array
    {
        return DB::table('platform_operation_events')->latest('occurred_at')->latest('id')->limit(50)
            ->get(['id', 'category', 'source', 'operation', 'status', 'message', 'duration_ms', 'match_id', 'occurred_at'])
            ->map(fn ($event): array => [...(array) $event, 'occurred_at' => $this->iso($event->occurred_at)])->all();
    }

    public function queues(): array
    {
        $connection = config('pixelstats.queue_connection');
        $configuration = config('queue.connections.'.$connection);
        $queueNames = ['pixelstats', 'pixelstats-football', 'strataz', 'strataz-football'];
        $queued = collect();
        $failed = collect();
        $ready = $reserved = $delayed = $failedCount = 0;
        if (($configuration['driver'] ?? null) === 'database') {
            $query = DB::connection($configuration['connection'] ?? null)->table($configuration['table'])->whereIn('queue', $queueNames);
            $ready = (clone $query)->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp)->count();
            $reserved = (clone $query)->whereNotNull('reserved_at')->count();
            $delayed = (clone $query)->whereNull('reserved_at')->where('available_at', '>', now()->timestamp)->count();
            $queued = (clone $query)->latest('id')->limit(20)->get()->map(fn ($row): array => [
                ...$this->jobInfo($row->payload), 'id' => 'queued-'.$row->id, 'queue' => $row->queue,
                'status' => $row->reserved_at !== null ? 'running' : ($row->available_at > now()->timestamp ? 'delayed' : 'queued'),
                'at' => CarbonImmutable::createFromTimestampUTC($row->created_at)->toIso8601String(), 'attempts' => $row->attempts,
            ]);
        }
        if (in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $query = DB::connection(config('queue.failed.database'))->table(config('queue.failed.table'))->whereIn('queue', $queueNames);
            $failedCount = (clone $query)->count();
            $failed = (clone $query)->latest('failed_at')->limit(20)->get()->map(fn ($row): array => [
                ...$this->jobInfo($row->payload), 'id' => 'failed-'.$row->id, 'queue' => $row->queue,
                'status' => 'failed', 'at' => $this->iso($row->failed_at), 'attempts' => null,
            ]);
        }

        return [
            'driver' => $configuration['driver'] ?? 'unknown', 'ready' => $ready, 'running' => $reserved, 'delayed' => $delayed,
            'failed' => $failedCount, 'jobs' => $queued->concat($failed)->sortByDesc('at')->values()->all(),
        ];
    }

    private function jobInfo(string $payload): array
    {
        $data = json_decode($payload, true);
        $class = is_string($data['displayName'] ?? null) ? $data['displayName'] : '';
        $command = data_get($data, 'data.command', '');
        $matchId = null;
        $sport = match ($class) {
            PrepareFootballFixture::class => 'football',
            PrepareNflGame::class, ForceRefreshNflGameData::class, RefreshViewedNflGameData::class, FinalizeNflGame::class => 'nfl',
            default => null,
        };
        if (in_array($class, [CaptureMatchOdds::class, PrepareArchivedAnalysis::class, ReconcileArchivedMatch::class, RecoverCustomParlayMarketData::class, CorrectArchivedMatch::class, SyncAdminCalendar::class], true) && is_string($command)
            && preg_match('/s:6:"league";s:\d+:"(nfl|football)";/', $command, $matches)) {
            $sport = $matches[1];
        }
        if ($sport !== null && is_string($command) && preg_match('/s:\d+:"(?:gameId|fixtureId|matchId)";i:(\d+);/', $command, $matches)) {
            $matchId = (int) $matches[1];
        }

        return [
            'label' => self::JOB_LABELS[$class] ?? 'Tarea de la plataforma', 'sport' => $sport,
            'match_id' => $matchId,
            'retry_kind' => $class === CorrectArchivedMatch::class ? 'correction' : ($matchId !== null ? 'match' : match ($class) {
                SyncAdminCalendar::class => $sport !== null ? 'calendar' : null,
                ReconcilePendingPortfolioBets::class => 'portfolio',
                default => null,
            }),
        ];
    }

    public function retryMatch(User $actor, string $sport, int $matchId): void
    {
        $job = DB::transaction(function () use ($sport, $matchId) {
            $game = $this->matchesQuery($sport)->lockForUpdate()->findOrFail($matchId);
            if ($this->recentlyQueued($game)) {
                throw new AdminOperationException('El partido ya tiene una actualización en curso.');
            }
            if ($game->finalized_at !== null) {
                if (! $game->isFinal() || $game->final_snapshot === null) {
                    throw new AdminOperationException('El archivo final del partido no está disponible.');
                }
                $this->limit('match:'.$sport.':'.$matchId, 60);

                if (! $game->analyses()->exists() && in_array($game->status, ['FT', 'AOT'], true)) {
                    $quota = $this->providers->quotaSnapshot('gemini');
                    if (! $quota['configured'] || $quota['remaining'] <= 0) {
                        throw new AdminOperationException('Gemini no está configurado o su cuota diaria está agotada.');
                    }

                    return new PrepareArchivedAnalysis($sport, $matchId);
                }

                return new ReconcileArchivedMatch($sport, $matchId);
            }
            if ($game instanceof NflGame && $game->isFinal() && $game->kickoff_at->isFuture()) {
                throw new AdminOperationException('El cierre de este partido se habilitará después de la hora programada.');
            }
            $closing = $game->isFinal() || $game->kickoff_at->lte(now()->subHours($sport === 'football' ? 3 : 8));
            $this->ensureQuota($sport, $closing ? 'closing' : 'detail');
            $this->limit('match:'.$sport.':'.$matchId, 60);
            $game->update(['detail_requested_at' => now(), 'detail_status' => 'queued', 'next_refresh_at' => null]);
            if ($sport === 'football') {
                return new PrepareFootballFixture($matchId);
            }

            return $game->isFinal() || $game->kickoff_at->lte(now()->subHours(8)) ? new FinalizeNflGame($matchId) : new PrepareNflGame($matchId);
        }, 3);
        try {
            if ($job instanceof ReconcileArchivedMatch) {
                app(CustomParlayMarketDataService::class)->retryMatch($sport, $matchId);
            }
            dispatch($job);
        } catch (Throwable $exception) {
            $this->matchesQuery($sport)->whereKey($matchId)->whereNull('finalized_at')->where('detail_status', 'queued')->update(['detail_status' => 'error']);
            $this->monitor->record('admin', $sport, 'retry_match', 'error', 'No se pudo encolar la operación.', matchId: $matchId, actorId: $actor->id);
            throw new AdminOperationException('No se pudo programar la actualización.', previous: $exception);
        }
        $this->monitor->record('admin', $sport, 'retry_match', 'queued', 'Reintento solicitado por un administrador.', matchId: $matchId, actorId: $actor->id);
    }

    public function retryCalendar(User $actor, string $sport): void
    {
        $this->ensureQuota($sport, 'calendar');
        $this->limit('calendar:'.$sport, 300);
        try {
            SyncAdminCalendar::dispatch($sport);
        } catch (Throwable $exception) {
            $this->monitor->record('admin', $sport, 'retry_calendar', 'error', 'No se pudo encolar la operación.', actorId: $actor->id);
            throw new AdminOperationException('No se pudo programar la sincronización.', previous: $exception);
        }
        $this->monitor->record('admin', $sport, 'retry_calendar', 'queued', 'Sincronización solicitada por un administrador.', actorId: $actor->id);
    }

    public function correctArchive(User $actor, string $sport, int $matchId): void
    {
        $game = $this->matchesQuery($sport)->findOrFail($matchId);
        if ($game->finalized_at === null || ! $game->isFinal() || $game->final_snapshot === null) {
            throw new AdminOperationException('El archivo final del partido no está disponible.');
        }
        $this->ensureQuota($sport, 'closing');
        $this->limit('archive-correction:'.$sport.':'.$matchId, 1800);
        CorrectArchivedMatch::dispatch($sport, $matchId, $actor->id);
        $this->monitor->record('admin', $sport, 'correct_archive', 'queued', 'Comprobación oficial del archivo solicitada.', matchId: $matchId, actorId: $actor->id);
    }

    public function retryPortfolio(User $actor): void
    {
        $this->limit('portfolio', 120);
        try {
            ReconcilePendingPortfolioBets::dispatch();
        } catch (Throwable $exception) {
            $this->monitor->record('admin', 'portfolio', 'reconcile_pending', 'error', 'No se pudo encolar la operación.', actorId: $actor->id);
            throw new AdminOperationException('No se pudo programar la revisión.', previous: $exception);
        }
        $this->monitor->record('admin', 'portfolio', 'reconcile_pending', 'queued', 'Revisión de liquidaciones solicitada.', actorId: $actor->id);
    }

    private function ensureQuota(string $sport, string $purpose): void
    {
        if (! $this->providers->sportsQuotaAvailable($sport === 'nfl' ? 'sports' : 'football', $purpose)) {
            throw new AdminOperationException('La integración no está configurada o la cuota disponible para esta operación está agotada o reservada.');
        }
    }

    private function limit(string $key, int $seconds): void
    {
        if (! RateLimiter::attempt(config('pixelstats.cache_namespace').':admin:'.$key, 1, fn (): bool => true, $seconds)) {
            throw new AdminOperationException('Ya se solicitó esta operación recientemente. Espera a que termine.');
        }
    }

    private function recentlyQueued(NflGame|FootballFixture $game): bool
    {
        return $game->finalized_at === null && in_array($game->detail_status, ['queued', 'loading'], true) && $game->updated_at->gt(now()->subMinutes(10));
    }

    private function iso(mixed $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toIso8601String();
    }
}
