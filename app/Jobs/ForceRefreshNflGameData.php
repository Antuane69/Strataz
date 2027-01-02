<?php

namespace App\Jobs;

use App\Models\NflGame;
use App\Services\NflDataService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class ForceRefreshNflGameData implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $timeout = 300;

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
        try {
            $lock->block(60);
        } catch (LockTimeoutException $exception) {
            throw new \RuntimeException('No se pudo iniciar la actualización forzada del partido.', previous: $exception);
        }

        try {
            $game = NflGame::find($this->gameId);
            if (! $game || $game->finalized_at !== null) {
                return;
            }

            $game->update(['detail_status' => 'loading']);
            $detail = $data->refreshAllSportsData($game->refresh());
            $game->refresh()->update([
                'detail' => $detail,
                'detail_updated_at' => now(),
                'detail_status' => ! empty($detail['warnings']) ? 'partial' : 'ready',
            ]);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        NflGame::whereKey($this->gameId)->update(['detail_status' => 'error']);
    }
}
