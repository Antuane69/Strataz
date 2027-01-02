<?php

namespace App\Console\Commands;

use App\Jobs\FinalizeNflGame;
use App\Jobs\PrepareFootballFixture;
use App\Jobs\PrepareNflGame;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\FootballAnalysisService;
use App\Services\FootballDataService;
use App\Services\FootballSettlementService;
use App\Services\MatchAnalysisService;
use App\Services\PickSettlementService;
use App\Services\PostMatchReviewService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

#[Signature('pixelstats:backfill-analyses {--sport=all : nfl, football o all} {--days=3 : Días hacia atrás y hacia adelante} {--limit=0 : Máximo por deporte; 0 procesa todos} {--dry-run : Solo muestra los pendientes}')]
#[Description('Genera análisis faltantes de partidos recientes y liquida picks pendientes')]
class BackfillMissingAnalyses extends Command
{
    protected $aliases = ['strataz:backfill-analyses'];

    public function handle(
        MatchAnalysisService $nflAnalyses,
        PickSettlementService $nflSettlements,
        FootballAnalysisService $footballAnalyses,
        FootballDataService $footballData,
        FootballSettlementService $footballSettlements,
    ): int {
        $sport = strtolower((string) $this->option('sport'));
        $days = filter_var($this->option('days'), FILTER_VALIDATE_INT);
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT);

        if (! in_array($sport, ['all', 'nfl', 'football'], true) || $days === false || $days < 0 || $days > 30 || $limit === false || $limit < 0) {
            $this->error('Opciones no válidas. Usa --sport=all|nfl|football, --days=0..30 y --limit=0 o un entero positivo.');

            return self::FAILURE;
        }

        $from = now()->toImmutable()->subDays($days);
        $to = now()->toImmutable()->addDays($days);
        $stats = ['procesados' => 0, 'analisis' => 0, 'retrospectivos' => 0, 'picks_liquidados' => 0, 'sin_datos' => 0, 'errores' => 0];

        if ($sport === 'all' || $sport === 'nfl') {
            $games = $this->nflCandidates($from, $to);
            if ($limit > 0) {
                $games = $games->take($limit);
            }
            $this->info('NFL: '.$games->count().' partidos pendientes.');
            if (! $this->option('dry-run')) {
                foreach ($games as $game) {
                    $this->processNfl($game, $nflAnalyses, $nflSettlements, $stats);
                }
            }
        }

        if ($sport === 'all' || $sport === 'football') {
            $fixtures = $this->footballCandidates($from, $to);
            if ($limit > 0) {
                $fixtures = $fixtures->take($limit);
            }
            $this->info('Fútbol: '.$fixtures->count().' partidos pendientes.');
            if (! $this->option('dry-run')) {
                foreach ($fixtures as $fixture) {
                    $this->processFootball($fixture, $footballAnalyses, $footballData, $footballSettlements, $stats);
                }
            }
        }

        if ($this->option('dry-run')) {
            $this->comment('Simulación terminada; no se consultaron proveedores ni se modificaron datos.');

            return self::SUCCESS;
        }

        $this->newLine();
        $this->info('Listo: '.$stats['procesados'].' revisados, '.$stats['analisis'].' análisis nuevos, '.$stats['retrospectivos'].' retrospectivos, '.$stats['picks_liquidados'].' picks liquidados, '.$stats['sin_datos'].' sin datos prepartido y '.$stats['errores'].' errores.');
        $this->comment('Los resultados retrospectivos se incluyen en el historial de desarrollo y se distinguen de los pronósticos prepartido.');

        return $stats['errores'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return Collection<int, NflGame> */
    private function nflCandidates(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return NflGame::query()
            ->with(['latestAnalysis.picks', 'analyses' => fn ($query) => $query->whereHas('picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved', 'retrospective']))->with('picks')])
            ->where(fn ($query) => $query->whereBetween('kickoff_at', [$from, $to])
                ->orWhere(fn ($pending) => $pending->where('kickoff_at', '<=', now())
                    ->whereHas('analyses.picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved', 'retrospective']))))
            ->orderBy('kickoff_at')->get()
            ->filter(fn (NflGame $game): bool => $this->nflNeedsBackfill($game))->values();
    }

    /** @return Collection<int, FootballFixture> */
    private function footballCandidates(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return FootballFixture::query()
            ->with(['latestAnalysis.picks', 'analyses' => fn ($query) => $query->whereHas('picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved', 'retrospective']))->with('picks')])
            ->where(fn ($query) => $query->whereBetween('kickoff_at', [$from, $to])
                ->orWhere(fn ($pending) => $pending->where('kickoff_at', '<=', now())
                    ->whereHas('analyses.picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved', 'retrospective']))))
            ->orderBy('kickoff_at')->get()
            ->filter(fn (FootballFixture $fixture): bool => $this->footballNeedsBackfill($fixture))->values();
    }

    private function nflNeedsBackfill(NflGame $game): bool
    {
        $analysis = $game->latestAnalysis;
        $missing = $analysis === null || ($analysis->content['mode'] ?? null) === 'context_only';
        $retryWithoutMarkets = $analysis !== null && $analysis->picks->isEmpty()
            && empty(data_get($analysis->input_snapshot, 'available_markets'))
            && ! empty(data_get($game->detail, 'odds.markets'));
        $pending = $game->analyses->flatMap->picks->contains(fn ($pick): bool => in_array($pick->result, ['pending', 'unresolved', 'retrospective'], true));

        return $missing || $retryWithoutMarkets || $pending;
    }

    private function footballNeedsBackfill(FootballFixture $fixture): bool
    {
        $analysis = $fixture->latestAnalysis;
        $retryWithoutMarkets = $analysis !== null && $analysis->picks->isEmpty()
            && empty(data_get($analysis->input_snapshot, 'available_markets'))
            && ! empty(data_get($fixture->detail, 'odds.markets'));
        $recoverHistoricalMarkets = $analysis !== null && $analysis->picks->isEmpty()
            && empty(data_get($analysis->input_snapshot, 'available_markets'))
            && $fixture->isFinal() && $fixture->kickoff_at->gte(now()->subDays(7));
        $pending = $fixture->analyses->flatMap->picks->contains(fn ($pick): bool => in_array($pick->result, ['pending', 'unresolved', 'retrospective'], true));

        return $analysis === null || $retryWithoutMarkets || $recoverHistoricalMarkets || $pending;
    }

    /** @param array{procesados: int, analisis: int, retrospectivos: int, picks_liquidados: int, sin_datos: int, errores: int} $stats */
    private function processNfl(NflGame $game, MatchAnalysisService $analyses, PickSettlementService $settlements, array &$stats): void
    {
        $stats['procesados']++;
        $analysisCount = $game->analyses()->count();
        $pendingCount = $this->pendingNflPicks($game);

        try {
            if ($game->isFinal()) {
                if ($game->finalized_at === null) {
                    FinalizeNflGame::dispatchSync($game->id);
                }

                $game->refresh()->loadMissing('latestAnalysis.picks');
                if ($this->needsRetrospective($game)) {
                    $analyses->generate($game, $game->detail ?? []);
                }

                $settlements->settle($game->refresh(), includeRetrospective: true);
                app(PostMatchReviewService::class)->refresh($game);
            } else {
                $game->update(['detail_requested_at' => $game->detail_requested_at ?? now(), 'next_refresh_at' => null]);
                $force = $game->isPregame() && empty(data_get($game->detail, 'odds.markets'));
                PrepareNflGame::dispatchSync($game->id, force: $force);
            }

            $game->refresh();
            $newAnalysis = $game->analyses()->count() > $analysisCount;
            $stats['analisis'] += $newAnalysis ? 1 : 0;
            $stats['retrospectivos'] += $newAnalysis && data_get($game->latestAnalysis()->first()?->content, 'mode') === 'retrospective' ? 1 : 0;
            $latest = $game->latestAnalysis()->first();
            if (empty(data_get($game->detail, 'odds.markets'))) {
                $stats['sin_datos']++;
                $this->warn('NFL #'.$game->id.': '.$this->missingAnalysisReason($game->detail ?? []));
            } elseif ($latest === null || ($latest->content['mode'] ?? null) === 'context_only') {
                $stats['sin_datos']++;
                $this->warn('NFL #'.$game->id.': '.$this->missingAnalysisReason($game->detail ?? []));
            }
            $stats['picks_liquidados'] += max(0, $pendingCount - $this->pendingNflPicks($game));
        } catch (Throwable $exception) {
            $stats['errores']++;
            $this->warn('NFL #'.$game->id.': '.$exception->getMessage());
        }
    }

    /** @param array{procesados: int, analisis: int, retrospectivos: int, picks_liquidados: int, sin_datos: int, errores: int} $stats */
    private function processFootball(
        FootballFixture $fixture,
        FootballAnalysisService $analyses,
        FootballDataService $data,
        FootballSettlementService $settlements,
        array &$stats,
    ): void {
        $stats['procesados']++;
        $analysisCount = $fixture->analyses()->count();

        try {
            if ($fixture->finalized_at === null) {
                $fixture->update(['detail_requested_at' => $fixture->detail_requested_at ?? now(), 'next_refresh_at' => null]);
                $force = $fixture->isPregame() && empty(data_get($fixture->detail, 'odds.markets'));
                PrepareFootballFixture::dispatchSync($fixture->id, $force);
                $fixture->refresh()->loadMissing('latestAnalysis.picks');
            }

            if ($fixture->isFinal()) {
                $data->recoverHistoricalOdds($fixture);
                $fixture->refresh()->loadMissing('latestAnalysis.picks');
            }

            $retrospective = $fixture->isLive() || ($fixture->isFinal() && $fixture->status !== 'CANC');
            if ($retrospective) {
                $analyses->generate($fixture, $fixture->detail ?? [], retrospective: true);
            }

            $fixture->refresh();
            $pendingBeforeSettlement = $this->pendingFootballPicks($fixture);
            if ($fixture->isFinal()) {
                $settlements->settle($fixture, includeRetrospective: true);
                app(PostMatchReviewService::class)->refresh($fixture);
            }

            $newAnalysis = $fixture->analyses()->count() > $analysisCount;
            $stats['analisis'] += $newAnalysis ? 1 : 0;
            $stats['retrospectivos'] += $newAnalysis && data_get($fixture->latestAnalysis()->first()?->content, 'mode') === 'retrospective' ? 1 : 0;
            if (empty(data_get($fixture->detail, 'odds.markets'))) {
                $stats['sin_datos']++;
                $this->warn('Fútbol #'.$fixture->id.': '.$this->missingAnalysisReason($fixture->detail ?? []));
            } elseif (! $fixture->latestAnalysis()->exists()) {
                $stats['sin_datos']++;
                $this->warn('Fútbol #'.$fixture->id.': '.$this->missingAnalysisReason($fixture->detail ?? []));
            }
            $stats['picks_liquidados'] += max(0, $pendingBeforeSettlement - $this->pendingFootballPicks($fixture));
        } catch (Throwable $exception) {
            $stats['errores']++;
            $this->warn('Fútbol #'.$fixture->id.': '.$exception->getMessage());
        }
    }

    private function needsRetrospective(NflGame $game): bool
    {
        $analysis = $game->latestAnalysis;

        return in_array($game->status, ['FT', 'AOT'], true)
            && ($analysis === null || ($analysis->content['mode'] ?? null) === 'context_only'
                || ($analysis->picks->isEmpty() && data_get($analysis->content, 'mode') !== 'retrospective'));
    }

    private function pendingNflPicks(NflGame $game): int
    {
        return $game->analyses()->whereHas('picks', fn ($query) => $query->whereIn('result', ['pending', 'unresolved', 'retrospective']))
            ->with(['picks' => fn ($query) => $query->whereIn('result', ['pending', 'unresolved', 'retrospective'])])->get()->sum(fn ($analysis): int => $analysis->picks->count());
    }

    private function pendingFootballPicks(FootballFixture $fixture): int
    {
        return $fixture->analyses()->whereHas('picks', fn ($query) => $query->whereIn('result', ['pending', 'unresolved', 'retrospective']))
            ->with(['picks' => fn ($query) => $query->whereIn('result', ['pending', 'unresolved', 'retrospective'])])->get()->sum(fn ($analysis): int => $analysis->picks->count());
    }

    private function missingAnalysisReason(array $detail): string
    {
        $warnings = collect($detail['warnings'] ?? []);
        $warning = $warnings->first(fn ($value, $key): bool => in_array($key, ['odds', 'fixture', 'final'], true) && is_string($value) && trim($value) !== '')
            ?? $warnings->first(fn ($value): bool => is_string($value) && trim($value) !== '');

        if ($warning) {
            return $warning;
        }

        return empty(data_get($detail, 'odds.markets'))
            ? 'No hay cuotas prepartido guardadas para construir picks.'
            : 'No se publicó el análisis de IA. Vuelve a intentarlo y revisa el registro de Laravel.';
    }
}
