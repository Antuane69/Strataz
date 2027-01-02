<?php

namespace App\Jobs;

use App\Services\PlatformMonitor;
use App\Services\PortfolioBetSettlementService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ReconcilePendingPortfolioBets implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public int $timeout = 90;

    public int $tries = 1;

    public function __construct()
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue('pixelstats');
    }

    public function handle(PortfolioBetSettlementService $settlements, PlatformMonitor $monitor): void
    {
        $start = hrtime(true);
        $count = $settlements->settlePending();
        $monitor->record('settlement', 'portfolio', 'reconcile_pending', 'success', $count.' apuestas personales liquidadas.', (int) ((hrtime(true) - $start) / 1_000_000));
    }

    public function failed(?\Throwable $exception): void
    {
        app(PlatformMonitor::class)->record('settlement', 'portfolio', 'reconcile_pending', 'error', 'No se completó la liquidación de apuestas.');
    }
}
