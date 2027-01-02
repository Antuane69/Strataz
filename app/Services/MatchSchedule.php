<?php

namespace App\Services;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\GameAnalysis;
use App\Models\NflGame;
use App\Models\PersonalBet;
use Carbon\CarbonImmutable;

class MatchSchedule
{
    public static function originalKickoff(GameAnalysis|FootballAnalysis $analysis): mixed
    {
        return data_get($analysis->input_snapshot, 'match.kickoff_at') ?? data_get($analysis->input_snapshot, 'kickoff_at');
    }

    public static function detailOddsCurrent(NflGame|FootballFixture $match, array $detail, GameAnalysis|FootballAnalysis|null $analysis = null): bool
    {
        $kickoff = data_get($detail, 'updates.odds_kickoff_at') ?? ($analysis === null ? null : self::originalKickoff($analysis));

        return $kickoff === null || (self::date($kickoff)?->eq($match->kickoff_at) ?? false);
    }

    public static function preserveOddsKickoff(NflGame|FootballFixture $match, CarbonImmutable $kickoff): ?array
    {
        if ($match->kickoff_at->eq($kickoff) || ! isset($match->detail['odds'])) {
            return null;
        }
        $detail = $match->detail;
        $detail['updates']['odds_kickoff_at'] ??= $match->kickoff_at->utc()->toIso8601String();

        return $detail;
    }

    public static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}/', $value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Exception) {
            return null;
        }
    }

    public static function reviewReason(NflGame|FootballFixture $match, mixed $originalKickoff): ?string
    {
        if ($match->status === 'CANC') {
            return null;
        }
        if (in_array($match->status, ['PST', 'POST', 'SUSP', 'ABD', 'AWD', 'WO'], true)) {
            return 'El encuentro fue aplazado, suspendido o no terminó normalmente; confirma las reglas de la casa.';
        }
        $original = self::date($originalKickoff);
        if ($original === null) {
            return 'No se pudo confirmar la hora original del encuentro; confirma las reglas de la casa.';
        }
        if (! $original->eq($match->kickoff_at)) {
            return 'El inicio cambió después del registro; confirma las reglas de la casa.';
        }

        return null;
    }

    public static function recommendationReason(PersonalBet $bet): ?string
    {
        $analysis = $bet->nflPick?->gameAnalysis ?? $bet->footballPick?->footballAnalysis;
        $match = $analysis instanceof GameAnalysis ? $analysis->nflGame : $analysis?->footballFixture;
        if ($match === null) {
            return null;
        }
        $original = self::originalKickoff($analysis);

        return self::reviewReason($match, $original)
            ?? self::reviewReason($match, data_get($bet->recommendation_snapshot, 'kickoff_at') ?? $original);
    }
}
