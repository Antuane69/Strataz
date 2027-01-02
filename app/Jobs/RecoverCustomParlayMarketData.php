<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\CustomParlayMarketDataService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class RecoverCustomParlayMarketData implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 120;

    public int $tries = 1;

    public function __construct(public string $league, public int $matchId)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue($league === 'football' ? 'pixelstats-football' : 'pixelstats');
    }

    public function uniqueId(): string
    {
        return $this->league.'|'.$this->matchId;
    }

    public function handle(CustomParlayMarketDataService $markets): void
    {
        $lock = Cache::lock(config('pixelstats.cache_namespace').':custom-market-recovery:'.$this->uniqueId(), 150);
        if (! $lock->get()) {
            return;
        }
        try {
            $match = $this->league === 'nfl' ? NflGame::find($this->matchId)
                : FootballFixture::where('league_id', config('pixelstats.football.league'))->find($this->matchId);
            if ($match !== null) {
                $markets->recover($match);
            }
        } finally {
            $lock->release();
        }
    }
}
