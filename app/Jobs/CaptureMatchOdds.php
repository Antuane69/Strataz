<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\FootballDataService;
use App\Services\MatchSchedule;
use App\Services\NflDataService;
use App\Services\OddsHistoryService;
use App\Services\ProviderClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class CaptureMatchOdds implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 300;

    public int $timeout = 75;

    public int $tries = 1;

    public function __construct(public string $league, public int $matchId, public bool $closing = false, public bool $recover = false)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue($league === 'football' ? 'pixelstats-football' : 'pixelstats');
    }

    public function uniqueId(): string
    {
        return $this->league.'|'.$this->matchId;
    }

    public function handle(ProviderClient $providers, NflDataService $nfl, FootballDataService $football, OddsHistoryService $history): void
    {
        $game = $this->league === 'nfl'
            ? NflGame::find($this->matchId)
            : FootballFixture::where('league_id', config('pixelstats.football.league'))->find($this->matchId);
        if (! $game || ($this->recover
                ? ($game->kickoff_at->isFuture() || $game->kickoff_at->lt(now()->subDays(7)) || (! $game->isLive() && ! in_array($game->status, ['FT', 'AOT'], true)))
                : ! $game->isPregame())) {
            return;
        }
        if (! $providers->sportsQuotaAvailable($this->league === 'nfl' ? 'sports' : 'football')) {
            return;
        }
        if ($this->recover && $history->closingCandidates($game)->where('origin', 'provider')->where('received_at', '>=', $game->kickoff_at->utc())->exists()) {
            return;
        }

        $minutes = $this->closing || $this->recover ? 0 : ($this->league === 'nfl' ? 360 : 180);
        $force = ! MatchSchedule::detailOddsCurrent($game, $game->detail ?? [], $game->latestAnalysis);
        if ($game instanceof NflGame) {
            $result = $providers->sports('odds', ['game' => $game->external_id], $minutes, $force);
            if ($result['error'] === null) {
                $nfl->odds($result['data'], $game, $result['fetched_at']);
            }
        } else {
            $result = $providers->football('odds', ['fixture' => $game->external_id], $minutes, $force);
            if ($result['error'] === null) {
                $football->odds($result['data'], $game, [], $result['fetched_at']);
            }
        }
    }
}
