<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\PersonalBet;
use Carbon\CarbonImmutable;

class CustomParlaySettlementService
{
    public function __construct(private PickSettlementService $nfl, private FootballMarketService $football, private CustomParlayMarketDataService $marketData) {}

    public function settle(PersonalBet $bet, bool $correction = false): bool
    {
        $snapshot = $bet->custom_parlay_snapshot;
        if ($snapshot === null || ! is_array($snapshot['legs'] ?? null) || $snapshot['legs'] === []) {
            return false;
        }
        $results = [];
        $matches = [];
        foreach ($snapshot['legs'] as $index => $leg) {
            $key = $leg['league'].'|'.$leg['match_id'];
            if (! array_key_exists($key, $matches)) {
                $matches[$key] = $leg['league'] === 'nfl' ? NflGame::find($leg['match_id']) : FootballFixture::where('league_id', config('pixelstats.football.league'))->find($leg['match_id']);
            }
            $results[] = $this->outcome($leg, $matches[$key], $index);
        }
        $outcomes = collect($results)->pluck('result');
        $scheduleReview = collect($results)->contains(fn (array $leg): bool => $leg['schedule_review']);
        $complete = $outcomes->every(fn (string $result): bool => in_array($result, ['won', 'lost', 'push', 'void'], true));
        $resolution = match (true) {
            $scheduleReview => 'pending',
            $outcomes->contains('lost') => 'lost',
            ! $complete => 'pending',
            $outcomes->every(fn (string $result): bool => $result === 'won') => 'won',
            $outcomes->every(fn (string $result): bool => in_array($result, ['push', 'void'], true)) => 'void',
            default => 'mixed_refund',
        };
        $state = ['legs' => $results, 'complete' => $complete, 'resolution' => $resolution];
        if ($bet->custom_parlay_results != $state) {
            $bet->custom_parlay_results = $state;
        }
        $automatic = ($correction || $scheduleReview) && $bet->automatic_settled_at !== null;
        if ($automatic && ! in_array($resolution, ['won', 'lost', 'void'], true)) {
            $bet->fill(['status' => 'pending', 'return_cents' => null, 'settled_date' => null, 'automatic_settled_at' => null, 'automatic_result' => null])->save();

            return true;
        }
        if (($bet->status !== 'pending' && ! $automatic) || ! in_array($resolution, ['won', 'lost', 'void'], true)) {
            if ($bet->isDirty('custom_parlay_results')) {
                $bet->save();
            }

            return false;
        }
        $return = match ($resolution) {
            'lost' => 0,
            'void' => $bet->stake_cents,
            'won' => PortfolioService::grossReturnCents($bet->stake_cents, $bet->odds),
        };
        $confirmed = collect($results)->when($resolution === 'lost', fn ($rows) => $rows->where('result', 'lost'))->pluck('confirmed_at')->filter()->max();
        $timezone = $bet->bet_timezone ?: 'UTC';
        $date = $confirmed === null ? now($timezone)->toDateString() : max($bet->bet_date->toDateString(), CarbonImmutable::parse($confirmed)->setTimezone($timezone)->toDateString());
        if ($return === null || $date > now($timezone)->toDateString()) {
            if ($automatic) {
                $bet->fill(['status' => 'pending', 'return_cents' => null, 'settled_date' => null, 'automatic_settled_at' => null, 'automatic_result' => null])->save();

                return true;
            }
            if ($bet->isDirty('custom_parlay_results')) {
                $bet->save();
            }

            return false;
        }
        $automaticResult = $resolution === 'void' && $outcomes->every(fn (string $result): bool => $result === 'push') ? 'push' : $resolution;
        if ($automatic && $bet->automatic_result === $automaticResult) {
            if ($bet->isDirty('custom_parlay_results')) {
                $bet->save();
            }

            return false;
        }
        $bet->fill(['status' => $resolution, 'return_cents' => $return, 'settled_date' => $date, 'automatic_settled_at' => now(), 'automatic_result' => $automaticResult])->save();

        return true;
    }

    private function outcome(array $leg, NflGame|FootballFixture|null $match, int $index): array
    {
        $result = 'pending';
        $reason = null;
        $confirmed = null;
        $observed = null;
        $scheduleReview = false;
        if ($match === null) {
            $result = 'unresolved';
            $reason = 'El encuentro ya no está disponible.';
        } elseif (($reason = MatchSchedule::reviewReason($match, data_get($leg, 'match.kickoff_at'))) !== null) {
            $result = 'unresolved';
            $scheduleReview = true;
        } elseif ($match->finalized_at !== null && $match->isFinal()) {
            $confirmedAt = CarbonImmutable::parse($match->final_snapshot['confirmed_at'] ?? $match->finalized_at)->max($match->finalized_at);
            $confirmed = $confirmedAt->utc()->toIso8601String();
            $snapshot = $match->final_snapshot;
            if ($match->status === 'CANC') {
                $result = 'void';
            } elseif ($match instanceof NflGame && in_array($match->status, ['FT', 'AOT'], true)) {
                $home = data_get($snapshot, 'game.scores.home.total');
                $away = data_get($snapshot, 'game.scores.away.total');
                $result = is_numeric($home) && is_numeric($away) ? $this->nfl->outcome($leg, (int) $home, (int) $away, data_get($snapshot, 'detail', [])) : 'unresolved';
            } elseif ($match instanceof FootballFixture && $match->status === 'FT') {
                $home = data_get($snapshot, 'fixture.score.fulltime.home');
                $away = data_get($snapshot, 'fixture.score.fulltime.away');
                $result = is_numeric($home) && is_numeric($away) ? $this->football->outcome($leg, (int) $home, (int) $away, $snapshot['fixture'] ?? []) : 'unresolved';
            } else {
                $result = 'unresolved';
            }
            if ($result === 'unresolved' && $reason === null) {
                $evidence = $this->marketData->confirmedEvidence($match, $leg);
                if ($evidence !== null) {
                    $result = $evidence['result'];
                    $confirmed = $evidence['confirmed_at'];
                    $observed = $evidence['observed'] ?? null;
                } else {
                    $reason = 'Falta información final para validar esta selección.';
                }
            }
        }

        return ['index' => $index, 'result' => $result, 'observed' => $observed, 'confirmed_at' => $confirmed, 'reason' => $reason, 'schedule_review' => $scheduleReview];
    }
}
