<?php

namespace App\Console\Commands;

use App\Jobs\ReconcileArchivedMatch;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\MatchSchedule;
use App\Services\OddsHistoryService;
use App\Services\PortfolioBetSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:review-match-schedules')]
#[Description('Revisa liquidaciones históricas cuando la hora del encuentro necesita confirmación')]
class ReviewMatchSchedules extends Command
{
    protected $aliases = ['strataz:review-match-schedules'];

    public function handle(PortfolioBetSettlementService $settlements): int
    {
        $reviewed = 0;
        foreach ([NflGame::query(), FootballFixture::where('league_id', config('pixelstats.football.league'))] as $query) {
            $query->whereNotNull('finalized_at')->whereNotNull('final_snapshot')->whereHas('analyses.picks')
                ->with('analyses')->chunkById(50, function ($matches) use (&$reviewed): void {
                    foreach ($matches as $match) {
                        if ($match->analyses->contains(fn ($analysis): bool => MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis)) !== null)) {
                            ReconcileArchivedMatch::dispatchSync(OddsHistoryService::league($match), $match->id);
                            $reviewed++;
                        }
                    }
                });
        }

        $reopened = 0;
        PersonalBet::whereNotNull('automatic_settled_at')
            ->where(fn ($query) => $query->whereNotNull('nfl_pick_id')->orWhereNotNull('football_pick_id')->orWhereNotNull('custom_parlay_snapshot'))
            ->select('id')->chunkById(100, function ($bets) use ($settlements, &$reopened): void {
                foreach ($bets as $bet) {
                    if ($settlements->settleBet($bet->id)) {
                        $reopened++;
                    }
                }
            });

        $this->info('Partidos revisados: '.$reviewed.'. Apuestas automáticas adicionales revisadas: '.$reopened.'.');

        return self::SUCCESS;
    }
}
