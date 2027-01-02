<?php

namespace App\Console\Commands;

use App\Services\PlatformMonitor;
use App\Services\PortfolioBetSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:settle-personal-bets')]
#[Description('Liquida apuestas personales pendientes vinculadas a picks ya confirmados')]
class SettlePersonalBets extends Command
{
    protected $aliases = ['strataz:settle-personal-bets'];

    public function handle(PortfolioBetSettlementService $settlements): int
    {
        $started = hrtime(true);
        $count = $settlements->settlePending();
        app(PlatformMonitor::class)->record('settlement', 'portfolio', 'reconcile_pending', 'success', $count.' apuestas personales liquidadas.', (int) ((hrtime(true) - $started) / 1_000_000));
        $this->info('Apuestas personales liquidadas: '.$count.'.');

        return self::SUCCESS;
    }
}
