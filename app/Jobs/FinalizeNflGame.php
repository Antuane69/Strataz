<?php

namespace App\Jobs;

use App\Models\NflGame;
use App\Services\NflDataService;
use App\Services\PickSettlementService;
use App\Services\PostMatchReviewService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class FinalizeNflGame implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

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

    public function handle(NflDataService $data, PickSettlementService $settlements): void
    {
        $lock = Cache::lock(config('pixelstats.cache_namespace').':prepare:'.$this->gameId, 330);
        if (! $lock->get()) {
            return;
        }

        try {
            $game = NflGame::find($this->gameId);
            if (! $game || $game->finalized_at !== null || $game->kickoff_at->isFuture()) {
                return;
            }

            $game->update([
                'final_sync_attempted_at' => now(), 'final_sync_status' => 'loading',
                ...($game->isFinal() ? ['detail_status' => 'loading'] : []),
            ]);
            $result = $data->finalData($game);

            DB::transaction(function () use ($game, $result, $settlements): void {
                $stored = NflGame::whereKey($game->id)->lockForUpdate()->firstOrFail();
                if ($stored->finalized_at !== null) {
                    return;
                }

                $snapshot = $result['snapshot'];
                if ($snapshot !== null && ($stored->status !== data_get($snapshot, 'game.game.status.short') || $stored->scores != data_get($snapshot, 'game.scores'))) {
                    $stored->update([
                        'final_sync_status' => 'partial',
                        ...($stored->isFinal() ? ['detail_status' => 'partial'] : []),
                    ]);

                    return;
                }

                $stored->update([
                    'detail' => $result['detail'], 'detail_updated_at' => now(),
                    'final_sync_status' => $result['status'],
                    ...($stored->isFinal() ? ['detail_status' => $result['status']] : []),
                ]);

                if ($snapshot !== null) {
                    $stored->update(['final_snapshot' => $snapshot, 'finalized_at' => now(), 'next_refresh_at' => null]);
                    $settlements->settle($stored, includeRetrospective: true);
                }
            }, 3);
            app(PostMatchReviewService::class)->refresh($game);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        NflGame::whereKey($this->gameId)->whereNull('finalized_at')->update([
            'final_sync_status' => 'error', 'final_sync_attempted_at' => now(), 'detail_status' => 'error',
        ]);
    }
}
