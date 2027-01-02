<?php

namespace App\Jobs;

use App\Services\FootballDataService;
use App\Services\NflDataService;
use App\Services\PlatformMonitor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncAdminCalendar implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public string $league)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue($league === 'football' ? 'pixelstats-football' : 'pixelstats');
    }

    public function uniqueId(): string
    {
        return $this->league;
    }

    public function handle(NflDataService $nfl, FootballDataService $football, PlatformMonitor $monitor): void
    {
        $started = hrtime(true);
        $offsets = $this->league === 'football' ? [-1, 0, 1] : range(-1, (int) config('pixelstats.sports.date_window'));
        $failed = 0;
        foreach ($offsets as $offset) {
            $date = now('UTC')->addDays($offset)->toDateString();
            $result = $this->league === 'football' ? $football->syncDate($date, 0, true) : $nfl->syncDate($date, 0, true);
            $failed += (int) ($result['error'] !== null);
        }
        $monitor->calendar($this->league, 'retry', count($offsets), $failed, $started);
    }

    public function failed(?\Throwable $exception): void
    {
        app(PlatformMonitor::class)->record('calendar', $this->league, 'retry', 'error', 'La sincronización no pudo completarse.');
    }
}
