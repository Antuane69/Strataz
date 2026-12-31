<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\FootballDataService;
use App\Services\NflDataService;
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
        $this->onConnection(config('strataz.queue_connection'));
        $this->onQueue($league === 'football' ? 'strataz-football' : 'strataz');
    }

    public function uniqueId(): string
    {
        return $this->league.'|'.$this->matchId;
    }

    public function handle(ProviderClient $providers, NflDataService $nfl, FootballDataService $football): void
    {
        $game = $this->league === 'nfl'
            ? NflGame::find($this->matchId)
            : FootballFixture::where('league_id', config('strataz.football.league'))->find($this->matchId);
        if (! $game || ($this->recover
                ? ($game->kickoff_at->isFuture() || $game->kickoff_at->lt(now()->subDays(7)) || (! $game->isLive() && ! in_array($game->status, ['FT', 'AOT'], true)))
                : ! $game->isPregame())) {
            return;
        }
        $quota = $providers->quotaSnapshot($this->league === 'nfl' ? 'sports' : 'football');
        if (! $quota['configured'] || $quota['remaining'] <= 0) {
            return;
        }

        $minutes = $this->closing || $this->recover ? 0 : ($this->league === 'nfl' ? 360 : 180);
        if ($game instanceof NflGame) {
            $result = $providers->sports('odds', ['game' => $game->external_id], $minutes);
            if ($result['error'] === null) {
                $nfl->odds($result['data'], $game, $result['fetched_at']);
            }
        } else {
            $result = $providers->football('odds', ['fixture' => $game->external_id], $minutes);
            if ($result['error'] === null) {
                $football->odds($result['data'], $game, [], $result['fetched_at']);
            }
        }
    }
}
