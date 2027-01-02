<?php

namespace App\Jobs;

use App\Models\NflGame;
use App\Services\NflDataService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RefreshViewedNflGameData implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public int $gameId)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue('pixelstats');
    }

    public function uniqueId(): string
    {
        return (string) $this->gameId;
    }

    public function handle(NflDataService $data): void
    {
        $lock = Cache::lock(config('pixelstats.cache_namespace').':prepare:'.$this->gameId, 330);
        if (! $lock->get()) {
            return;
        }

        try {
            $game = NflGame::find($this->gameId);
            if (! $game || $game->isFinal() || $game->finalized_at !== null
                || ($game->detail_updated_at !== null && $game->detail_updated_at->gt(now()->subMinutes(config('pixelstats.detail_view_minutes'))))) {
                return;
            }

            $game->update(['detail_status' => 'loading']);
            $detail = $data->refreshViewedGame($game->refresh());
            $game->refresh();

            $waitingForFinalStats = in_array($game->status, ['FT', 'AOT'], true)
                && $game->kickoff_at->gte(now()->subDays(2))
                && (empty($detail['game_stats']) || ! is_numeric(data_get($game->scores, 'home.total')) || ! is_numeric(data_get($game->scores, 'away.total')));
            $waitingForFinalScoring = in_array($game->status, ['FT', 'AOT'], true)
                && $game->kickoff_at->gte(now()->subHours(8)) && ! $game->scoringMatchesCalendar();
            $nextRefreshAt = $game->isFinal()
                ? ($waitingForFinalStats || $waitingForFinalScoring ? now()->addMinutes(config('pixelstats.detail_view_minutes')) : null)
                : $game->next_refresh_at;

            $game->update([
                'detail' => $detail,
                'detail_updated_at' => now(),
                'detail_status' => ! empty($detail['warnings']) ? 'partial' : 'ready',
                'next_refresh_at' => $nextRefreshAt,
            ]);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        NflGame::whereKey($this->gameId)->update([
            'detail_status' => 'error',
            'next_refresh_at' => now()->addMinutes(config('pixelstats.detail_view_minutes')),
        ]);
    }
}
