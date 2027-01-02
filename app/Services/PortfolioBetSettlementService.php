<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\PersonalBet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class PortfolioBetSettlementService
{
    private const FINAL_RESULTS = ['won', 'lost', 'push', 'void'];

    public function settleGame(NflGame|FootballFixture $game, bool $correction = false): int
    {
        if ($game->finalized_at === null || ! $game->isFinal()) {
            return 0;
        }
        $query = PersonalBet::query();
        if ($game instanceof NflGame) {
            $query->whereHas('nflPick.gameAnalysis', fn (Builder $analysis) => $analysis->where('nfl_game_id', $game->id));
        } else {
            $query->whereHas('footballPick.footballAnalysis', fn (Builder $analysis) => $analysis->where('football_fixture_id', $game->id));
        }

        $count = $this->settleSelectedBets($query->where(fn (Builder $eligible) => $eligible->where('status', 'pending')->orWhereNotNull('automatic_settled_at')), $correction);
        $custom = PersonalBet::whereIn('id', DB::table('personal_bet_parlay_matches')->where('league', OddsHistoryService::league($game))->where('match_id', $game->id)->select('personal_bet_id'));

        return $count + $this->settleSelectedBets($custom, $correction);
    }

    public function settlePending(): int
    {
        $custom = PersonalBet::whereNotNull('custom_parlay_snapshot')->where(fn (Builder $query) => $query->where('status', 'pending')->orWhereNull('custom_parlay_results')->orWhere('custom_parlay_results->complete', false));

        return $this->settleQuery(PersonalBet::query()) + $this->settleSelectedBets($custom);
    }

    private function settleSelectedBets(Builder $query, bool $correction = false): int
    {
        $count = 0;
        $query->select('id')->chunkById(100, function ($bets) use (&$count, $correction): void {
            foreach ($bets as $bet) {
                if ($this->settleBet($bet->id, $correction)) {
                    $count++;
                }
            }
        });

        return $count;
    }

    private function settleQuery(Builder $query): int
    {
        $count = 0;
        $query->where('status', 'pending')
            ->where(function (Builder $linked): void {
                $linked->whereHas('nflPick', fn (Builder $pick) => $pick->whereIn('result', self::FINAL_RESULTS)->whereNotNull('settled_at')
                    ->whereHas('gameAnalysis.nflGame', fn (Builder $game) => $game->whereNotNull('finalized_at')->whereIn('status', ['FT', 'AOT', 'CANC', 'ABD'])))
                    ->orWhereHas('footballPick', fn (Builder $pick) => $pick->whereIn('result', self::FINAL_RESULTS)->whereNotNull('settled_at')
                        ->whereHas('footballAnalysis.footballFixture', fn (Builder $fixture) => $fixture->whereNotNull('finalized_at')->whereIn('status', ['FT', 'CANC'])));
            })
            ->select('id')->chunkById(100, function ($bets) use (&$count): void {
                foreach ($bets as $bet) {
                    if ($this->settleBet($bet->id)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    public function settleBet(int $betId, bool $correction = false): bool
    {
        return DB::transaction(function () use ($betId, $correction): bool {
            $bet = PersonalBet::whereKey($betId)->lockForUpdate()->first();
            if ($bet?->custom_parlay_snapshot !== null) {
                return app(CustomParlaySettlementService::class)->settle($bet, $correction);
            }
            $wasAutomatic = $bet?->automatic_settled_at !== null;
            $automatic = $correction && $wasAutomatic;
            if ($bet === null || ($bet->status !== 'pending' && ! $wasAutomatic) || ($bet->nfl_pick_id === null) === ($bet->football_pick_id === null)) {
                return false;
            }
            if ($bet->nfl_pick_id !== null) {
                $bet->load('nflPick:id,game_analysis_id,result,settled_at', 'nflPick.gameAnalysis:id,nfl_game_id,input_snapshot', 'nflPick.gameAnalysis.nflGame:id,status,finalized_at,kickoff_at');
                $pick = $bet->nflPick;
                $game = $pick?->gameAnalysis?->nflGame;
            } else {
                $bet->load('footballPick:id,football_analysis_id,result,settled_at', 'footballPick.footballAnalysis:id,football_fixture_id,input_snapshot', 'footballPick.footballAnalysis.footballFixture:id,status,finalized_at,kickoff_at');
                $pick = $bet->footballPick;
                $game = $pick?->footballAnalysis?->footballFixture;
            }
            if (MatchSchedule::recommendationReason($bet) !== null) {
                return $wasAutomatic && $this->reopen($bet);
            }
            if ($wasAutomatic && ! $automatic) {
                return false;
            }
            if ($pick === null || $pick->settled_at === null || ! in_array($pick->result, self::FINAL_RESULTS, true)
                || $game === null || ! $game->isFinal() || $game->finalized_at === null) {
                return $automatic && $this->reopen($bet);
            }
            if ($automatic && $bet->automatic_result === $pick->result) {
                return false;
            }

            $return = match ($pick->result) {
                'won' => PortfolioService::grossReturnCents($bet->stake_cents, $bet->odds),
                'lost' => 0,
                'push', 'void' => $bet->stake_cents,
            };
            if ($return === null) {
                return $automatic && $this->reopen($bet);
            }

            $timezone = $bet->bet_timezone ?: 'UTC';
            $confirmedAt = $pick->settled_at->gte($game->finalized_at) ? $pick->settled_at : $game->finalized_at;
            $date = max($bet->bet_date->toDateString(), $confirmedAt->setTimezone($timezone)->toDateString());
            if ($date > now($timezone)->toDateString()) {
                return false;
            }

            $bet->update([
                'status' => in_array($pick->result, ['push', 'void'], true) ? 'void' : $pick->result,
                'return_cents' => $return, 'settled_date' => $date,
                'automatic_settled_at' => now(), 'automatic_result' => $pick->result,
            ]);

            return true;
        }, 3);
    }

    private function reopen(PersonalBet $bet): bool
    {
        return $bet->update(['status' => 'pending', 'return_cents' => null, 'settled_date' => null, 'automatic_settled_at' => null, 'automatic_result' => null]);
    }
}
