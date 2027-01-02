<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\FootballSettlementService;
use App\Services\PickSettlementService;
use App\Services\PlatformMonitor;
use App\Services\PostMatchReviewService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class ReconcileArchivedMatch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public int $timeout = 90;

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

    public function handle(PickSettlementService $nfl, FootballSettlementService $football, PlatformMonitor $monitor): void
    {
        $start = hrtime(true);
        $reviewed = DB::transaction(function () use ($nfl, $football): bool {
            $game = $this->league === 'football'
                ? FootballFixture::where('league_id', config('pixelstats.football.league'))->lockForUpdate()->find($this->matchId)
                : NflGame::whereKey($this->matchId)->lockForUpdate()->first();
            if (! $game || $game->finalized_at === null || $game->final_snapshot === null || ! $game->isFinal()) {
                return false;
            }
            if ($game instanceof NflGame) {
                $game->detail = $game->final_snapshot['detail'] ?? $game->detail;
                $nfl->settle($game, includeRetrospective: true);
            } else {
                $football->settle($game, includeRetrospective: true);
            }

            return true;
        }, 3);
        if ($reviewed) {
            $match = $this->league === 'football' ? FootballFixture::find($this->matchId) : NflGame::find($this->matchId);
            if ($match !== null) {
                app(PostMatchReviewService::class)->refresh($match);
            }
        }
        $monitor->record('settlement', $this->league, 'reconcile_match', $reviewed ? 'success' : 'skipped', $reviewed ? 'Se revisaron los resultados pendientes y la vigencia de las fechas con el archivo final.' : 'El archivo final no está disponible.', (int) ((hrtime(true) - $start) / 1_000_000), $this->matchId);
    }

    public function failed(?\Throwable $exception): void
    {
        app(PlatformMonitor::class)->record('settlement', $this->league, 'reconcile_match', 'error', 'La revisión de resultados no pudo completarse.', matchId: $this->matchId);
    }
}
