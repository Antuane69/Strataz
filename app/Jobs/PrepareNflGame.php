<?php

namespace App\Jobs;

use App\Models\NflGame;
use App\Services\MatchAnalysisService;
use App\Services\NflDataService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PrepareNflGame implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $gameId, public bool $force = false)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue('pixelstats');
    }

    public function uniqueId(): string
    {
        return (string) $this->gameId;
    }

    public function handle(NflDataService $data, MatchAnalysisService $analyses): void
    {
        $lock = Cache::lock(config('pixelstats.cache_namespace').':prepare:'.$this->gameId, 330);
        if (! $lock->get()) {
            return;
        }

        try {
            $game = NflGame::with(['homeTeam', 'awayTeam'])->find($this->gameId);
            if (! $game || $game->finalized_at !== null || $game->isFinal()) {
                return;
            }
            if ($game->next_refresh_at?->isFuture() && ! $game->requiresDetailUpgrade() && ! $game->requiresScoringSync()) {
                return;
            }

            $game->update(['detail_status' => 'loading', 'detail_requested_at' => $game->detail_requested_at ?? now()]);
            $data->syncDate($game->kickoff_at->utc()->toDateString());
            $game->refresh();
            if ($game->isFinal()) {
                $game->update(['detail_status' => 'pending']);

                return;
            }
            $detail = $data->detail($game, $this->force);
            $game->update(['detail' => $detail, 'detail_updated_at' => now()]);
            $analysisFailed = false;

            if ($analyses->needsAnalysis($game, $detail)) {
                try {
                    $analyses->generate($game, $detail);
                } catch (RuntimeException $exception) {
                    Log::warning('No se publicó un análisis de PixelStats.', ['game_id' => $game->id, 'reason' => $exception->getMessage()]);
                    $analysisFailed = true;
                }
            }

            $game->refresh();
            $minutes = $game->isLive() || (! $game->isFinal() && ! $game->isPregame())
                ? config('pixelstats.live_minutes')
                : ($game->kickoff_at->lte(now()->addHours(6)) ? config('pixelstats.near_game_minutes') : config('pixelstats.detail_minutes'));

            if ($analysisFailed) {
                $minutes = min($minutes, 60);
            }

            $waitingForFinalStats = in_array($game->status, ['FT', 'AOT'], true)
                && $game->kickoff_at->gte(now()->subDays(2))
                && (empty($detail['game_stats']) || ! isset($detail['scoring']) || ! is_numeric(data_get($game->scores, 'home.total')) || ! is_numeric(data_get($game->scores, 'away.total')));
            $waitingForFinalScoring = in_array($game->status, ['FT', 'AOT'], true)
                && $game->kickoff_at->gte(now()->subHours(8)) && ! $game->scoringMatchesCalendar();

            $game->update([
                'detail_status' => $analysisFailed || ! empty($detail['warnings']) ? 'partial' : 'ready',
                'next_refresh_at' => $game->isFinal() && ! $waitingForFinalStats && ! $waitingForFinalScoring && ! ($analysisFailed && $game->kickoff_at->gte(now()->subDays(2))) ? null : now()->addMinutes($minutes),
            ]);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        NflGame::whereKey($this->gameId)->update([
            'detail_status' => 'error', 'next_refresh_at' => now()->addMinutes(30),
        ]);
    }
}
