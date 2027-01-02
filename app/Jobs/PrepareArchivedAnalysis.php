<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\FootballAnalysisService;
use App\Services\FootballSettlementService;
use App\Services\MatchAnalysisService;
use App\Services\PickSettlementService;
use App\Services\PostMatchReviewService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class PrepareArchivedAnalysis implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 240;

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

    public function handle(MatchAnalysisService $nfl, FootballAnalysisService $football, PickSettlementService $nflSettlements, FootballSettlementService $footballSettlements): void
    {
        $key = $this->league === 'football' ? config('pixelstats.cache_namespace').':football:prepare:' : config('pixelstats.cache_namespace').':prepare:';
        $lock = Cache::lock($key.$this->matchId, 270);
        if (! $lock->get()) {
            return;
        }

        try {
            $game = $this->league === 'football'
                ? FootballFixture::where('league_id', config('pixelstats.football.league'))->find($this->matchId)
                : NflGame::find($this->matchId);
            if (! $game || $game->finalized_at === null || $game->final_snapshot === null
                || ! in_array($game->status, ['FT', 'AOT'], true) || $game->analyses()->exists()) {
                return;
            }

            $detail = $game->final_snapshot['detail'] ?? [];
            if ($game instanceof NflGame) {
                $nfl->generate($game, $detail);
                $game->detail = $detail;
                $nflSettlements->settle($game, includeRetrospective: true);
            } else {
                $football->generate($game, $detail, retrospective: true);
                $footballSettlements->settle($game, includeRetrospective: true);
            }
            app(PostMatchReviewService::class)->refresh($game);
        } finally {
            $lock->release();
        }
    }
}
