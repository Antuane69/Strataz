<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OddsHistoryService
{
    public const CLOSING_WINDOW_MINUTES = 45;

    private array $closingCaptures = [];

    private array $closingOffers = [];

    private array $latestCaptures = [];

    private array $personalMatches = [];

    public static function league(NflGame|FootballFixture $match): string
    {
        return $match instanceof NflGame ? 'nfl' : 'football';
    }

    private static function normalize(string $value): string
    {
        return Str::lower(trim(preg_replace('/\s+/u', ' ', Str::ascii($value)) ?? $value));
    }

    public static function selectionKey(array $leg): ?string
    {
        $market = $leg['market'] ?? null;
        $side = $leg['selection'] ?? null;
        $line = $leg['line'] ?? null;
        $player = $leg['player_name'] ?? null;
        $team = $leg['team_side'] ?? null;
        if (! is_string($market) || ! filled($market) || mb_strlen($market) > 128
            || ! in_array($side, ['home', 'away', 'draw', 'over', 'under', 'at_least', 'yes', 'no'], true)
            || ($line !== null && ! is_numeric($line)) || (in_array($side, ['over', 'under', 'at_least'], true) && $line === null)
            || ($player !== null && (! is_string($player) || ! filled($player) || mb_strlen($player) > 160))
            || (str_starts_with($market, 'player_') && $player === null)
            || (str_starts_with($market, 'team_') && ! in_array($team, ['home', 'away'], true))) {
            return null;
        }

        return hash('sha256', json_encode([
            $market, $side, $line === null ? null : (float) $line,
            $player !== null ? self::normalize($player) : null,
            $player === null ? $team : null,
        ], JSON_THROW_ON_ERROR));
    }

    private function timestamp(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || ! filled($value)) {
            return null;
        }
        try {
            return CarbonImmutable::parse($value, 'UTC')->utc();
        } catch (\Exception) {
            return null;
        }
    }

    public function record(NflGame|FootballFixture $match, array $quotes, string $receivedAt, string $origin = 'provider', ?string $originalKickoff = null): int
    {
        $received = $this->timestamp($receivedAt);
        $kickoff = $originalKickoff === null ? $match->kickoff_at->utc() : $this->timestamp($originalKickoff);
        if ($received === null || $kickoff === null || $received->gt(now()->addMinute()) || ! in_array($origin, ['provider', 'saved', 'analysis'], true)) {
            return 0;
        }

        $offers = [];
        $lastSource = null;
        foreach ($quotes as $quote) {
            $key = self::selectionKey($quote);
            $book = $quote['bookmaker'] ?? null;
            $odds = $quote['odds'] ?? null;
            $observed = $this->timestamp($quote['observed_at'] ?? null);
            if ($key === null || ! is_string($book) || ! filled($book) || mb_strlen($book) > 128
                || ! is_numeric($odds) || (float) $odds <= 1 || (float) $odds >= 1_000_000_000 || $observed === null
                || $observed->gte($kickoff) || $observed->gt($received) || $observed->lt($kickoff->subDays(30))) {
                continue;
            }
            $line = $quote['line'] ?? null;
            if ($line !== null && abs((float) $line) >= 10_000_000) {
                continue;
            }
            $bookKey = self::normalize($book);
            $playerId = is_numeric($quote['player_id'] ?? null) ? (int) $quote['player_id'] : null;
            $team = in_array($quote['team_side'] ?? null, ['home', 'away'], true) ? $quote['team_side'] : null;
            $odd = round((float) $odds, 3);
            if ($odd <= 1) {
                continue;
            }
            $offerKey = hash('sha256', implode('|', [$key, $bookKey, $odd, $observed->toDateTimeString(), $playerId, $team]));
            $offers[$offerKey] = [
                'offer_key' => $offerKey, 'selection_key' => $key, 'market' => $quote['market'], 'selection' => $quote['selection'],
                'line' => $line, 'team_side' => $team, 'player_name' => $quote['player_name'] ?? null, 'player_id' => $playerId,
                'bookmaker' => trim($book), 'bookmaker_key' => $bookKey,
                'bookmaker_id' => is_numeric($quote['bookmaker_id'] ?? null) ? (int) $quote['bookmaker_id'] : null,
                'odds' => $odd, 'observed_at' => $observed->toDateTimeString(),
            ];
            $lastSource = $lastSource === null || $observed->gt($lastSource) ? $observed : $lastSource;
        }
        if ($offers === [] && $origin !== 'provider') {
            return 0;
        }
        ksort($offers);
        $league = self::league($match);
        $captureKey = hash('sha256', implode('|', [$league, $match->id, $kickoff->toDateTimeString(), $received->toDateTimeString(), $origin, ...array_keys($offers)]));

        $count = DB::transaction(function () use ($captureKey, $league, $match, $kickoff, $received, $lastSource, $origin, $offers): int {
            $created = DB::table('odds_captures')->insertOrIgnore([
                'capture_key' => $captureKey, 'league' => $league, 'match_id' => $match->id,
                'kickoff_at' => $kickoff->toDateTimeString(), 'received_at' => $received->toDateTimeString(),
                'last_source_at' => $lastSource?->toDateTimeString(), 'origin' => $origin, 'offer_count' => count($offers),
            ]);
            if ($created === 0) {
                return 0;
            }
            $captureId = DB::table('odds_captures')->where('capture_key', $captureKey)->value('id');
            foreach (array_chunk(array_values($offers), 250) as $batch) {
                DB::table('odds_observations')->insert(array_map(fn (array $offer): array => ['capture_id' => $captureId, ...$offer], $batch));
            }

            return count($offers);
        }, 3);
        $key = $this->key($match);
        unset($this->closingCaptures[$key], $this->latestCaptures[$key]);

        return $count;
    }

    public function captures(NflGame|FootballFixture $match): Builder
    {
        return DB::table('odds_captures')->where('league', self::league($match))->where('match_id', $match->id)
            ->where('kickoff_at', $match->kickoff_at->utc()->toDateTimeString());
    }

    private function queryOffers(NflGame|FootballFixture $match): Builder
    {
        return DB::table('odds_observations as o')->join('odds_captures as c', 'c.id', '=', 'o.capture_id')
            ->where('c.league', self::league($match))->where('c.match_id', $match->id)
            ->where('c.kickoff_at', $match->kickoff_at->utc()->toDateTimeString());
    }

    private function key(NflGame|FootballFixture $match): string
    {
        return self::league($match).'|'.$match->id.'|'.$match->kickoff_at->timestamp;
    }

    private function freshHours(NflGame|FootballFixture $match): int
    {
        return $match instanceof NflGame ? 6 : 3;
    }

    private function hasClose(NflGame|FootballFixture $match): bool
    {
        return $match->kickoff_at->lte(now()) && ($match->isLive() || in_array($match->status, ['FT', 'AOT'], true));
    }

    public function closingCandidates(NflGame|FootballFixture $match): Builder
    {
        $kickoff = $match->kickoff_at->utc();
        $fresh = $kickoff->subHours($this->freshHours($match))->toDateTimeString();

        return $this->captures($match)->whereBetween('received_at', [
            $kickoff->subMinutes(self::CLOSING_WINDOW_MINUTES)->toDateTimeString(), $kickoff->addDays(7)->toDateTimeString(),
        ])->where('offer_count', '>', 0)->where('last_source_at', '>=', $fresh)
            ->whereExists(function (Builder $query) use ($kickoff, $fresh): void {
                $query->selectRaw('1')->from('odds_observations')->whereColumn('capture_id', 'odds_captures.id')
                    ->where('odds', '>', 1)->where('observed_at', '>=', $fresh)->where('observed_at', '<', $kickoff->toDateTimeString())
                    ->whereColumn('observed_at', '<=', 'odds_captures.received_at');
            });
    }

    private function closingCapture(NflGame|FootballFixture $match): ?object
    {
        $key = $this->key($match);
        if (array_key_exists($key, $this->closingCaptures)) {
            return $this->closingCaptures[$key];
        }

        $kickoff = $match->kickoff_at->utc();
        $captures = $this->closingCandidates($match);
        foreach (['provider', 'saved'] as $origin) {
            $group = (clone $captures)->where('origin', $origin);
            $before = (clone $group)->where('received_at', '<', $kickoff->toDateTimeString())->latest('received_at')->latest('id')->first();
            $after = (clone $group)->where('received_at', '>=', $kickoff->toDateTimeString())
                ->latest('last_source_at')->oldest('received_at')->first();
            $selected = $after !== null && ($before === null || $before->last_source_at === null || $after->last_source_at > $before->last_source_at)
                ? $after : $before;
            if ($selected !== null) {
                return $this->closingCaptures[$key] = $selected;
            }
        }

        return $this->closingCaptures[$key] = null;
    }

    private function offersFrom(object $capture): Collection
    {
        return $this->closingOffers[$capture->id] ??= DB::table('odds_observations')->where('capture_id', $capture->id)->get()
            ->groupBy(fn ($offer): string => $offer->selection_key.'|'.$offer->bookmaker_key);
    }

    private function comparable(object $capture, array $leg, string $book): ?object
    {
        $key = self::selectionKey($leg);
        if ($key === null) {
            return null;
        }
        $offers = $this->offersFrom($capture)->get($key.'|'.self::normalize($book), collect());
        if ($offers->isEmpty()) {
            return null;
        }
        $latest = $offers->max('observed_at');
        $offers = $offers->where('observed_at', $latest)->values();
        if ($offers->pluck('odds')->unique()->count() !== 1 || $offers->pluck('player_id')->filter()->unique()->count() > 1
            || $offers->pluck('team_side')->filter()->unique()->count() > 1) {
            return null;
        }
        $offer = $offers->first(fn ($candidate): bool => $candidate->player_id !== null) ?? $offers->first();
        if (isset($leg['player_id'], $offer->player_id) && (int) $leg['player_id'] !== (int) $offer->player_id
            || isset($leg['team_side'], $offer->team_side) && $leg['team_side'] !== $offer->team_side) {
            return null;
        }

        return $offer;
    }

    private function latestCapture(NflGame|FootballFixture $match): ?object
    {
        $key = $this->key($match);
        if (array_key_exists($key, $this->latestCaptures)) {
            return $this->latestCaptures[$key];
        }
        $capture = $this->captures($match)->where('origin', 'provider')->latest('received_at')->latest('id')->first()
            ?? $this->captures($match)->where('origin', 'saved')->latest('received_at')->latest('id')->first();

        return $this->latestCaptures[$key] = $capture;
    }

    private function compare(NflGame|FootballFixture $match, array $leg, float $price, string $book, CarbonImmutable $registeredAt, ?CarbonImmutable $sourceAt = null): array
    {
        $result = [
            'status' => 'unavailable', 'reference_odds' => $price, 'reference_bookmaker' => $book,
            'closing_odds' => null, 'closing_observed_at' => null, 'closing_received_at' => null, 'closing_origin' => null,
            'clv' => null, 'latest_odds' => null, 'movement' => null, 'latest_observed_at' => null, 'reason' => null,
        ];
        if ($price <= 1 || self::selectionKey($leg) === null || blank($book)) {
            return [...$result, 'reason' => 'Selección, línea o casa de apuestas no identificable.'];
        }
        if ($registeredAt->gte($match->kickoff_at)) {
            return [...$result, 'status' => 'retrospective', 'reason' => 'La cuota se registró después del inicio del partido.'];
        }
        if (! $this->hasClose($match)) {
            if (in_array($match->status, ['CANC', 'ABD'], true)) {
                return [...$result, 'reason' => 'Partido cancelado o abandonado.'];
            }
            $capture = $this->latestCapture($match);
            $current = $capture ? $this->comparable($capture, $leg, $book) : null;
            if ($current && CarbonImmutable::parse($capture->received_at, 'UTC')->gte($registeredAt)
                && ($sourceAt === null || CarbonImmutable::parse($current->observed_at, 'UTC')->gte($sourceAt))) {
                $result['latest_odds'] = (float) $current->odds;
                $result['latest_observed_at'] = CarbonImmutable::parse($current->observed_at, 'UTC')->toIso8601String();
                $result['movement'] = round(((float) $current->odds / $price - 1) * 100, 2);
            }

            return [...$result, 'status' => 'pending', 'reason' => $current ? 'La referencia de cierre estará disponible tras el inicio.' : 'La selección y línea exactas no aparecen en la última captura.'];
        }

        $capture = $this->closingCapture($match);
        if ($capture === null) {
            return [...$result, 'reason' => 'Sin captura de cierre suficientemente reciente.'];
        }
        $closing = $this->comparable($capture, $leg, $book);
        if ($closing === null) {
            return [...$result, 'reason' => 'Sin cuota de cierre comparable para esa casa, selección y línea.'];
        }
        $observed = CarbonImmutable::parse($closing->observed_at, 'UTC');
        $received = CarbonImmutable::parse($capture->received_at, 'UTC');
        if ($observed->lt($match->kickoff_at->subHours($this->freshHours($match))) || $observed->gte($match->kickoff_at)
            || $observed->gt($received) || (float) $closing->odds <= 1 || $received->lt($registeredAt) || ($sourceAt !== null && $observed->lt($sourceAt))) {
            return [...$result, 'reason' => 'La referencia es anterior a la cuota registrada o ha perdido vigencia.'];
        }

        return [
            ...$result, 'status' => 'available', 'closing_odds' => (float) $closing->odds,
            'closing_observed_at' => $observed->toIso8601String(), 'closing_received_at' => $received->toIso8601String(),
            'closing_origin' => $capture->origin === 'saved' ? 'saved' : ($received->lt($match->kickoff_at) ? 'observed' : 'recovered'),
            'clv' => round(($price / (float) $closing->odds - 1) * 100, 2), 'reason' => null,
        ];
    }

    public function pickComparison(GamePick|FootballPick $pick): ?array
    {
        if ($pick->type !== 'individual' || ! is_numeric($pick->odds) || ! filled($pick->bookmaker)) {
            return null;
        }
        $analysis = $pick instanceof GamePick ? $pick->gameAnalysis : $pick->footballAnalysis;
        $match = $pick instanceof GamePick ? $analysis->nflGame : $analysis->footballFixture;
        if (($reason = MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis))) !== null) {
            return ['status' => 'unavailable', 'reason' => $reason, 'clv' => null];
        }
        if ($pick->result === 'retrospective' || $analysis->generated_at->gte($match->kickoff_at)) {
            return ['status' => 'retrospective', 'reason' => 'Pronóstico retrospectivo, fuera de la evaluación prepartido.', 'clv' => null];
        }
        $leg = [...$pick->only(['market', 'selection', 'line']), ...($pick->legs[0] ?? [])];

        return $this->compare($match, $leg, (float) $pick->odds, (string) $pick->bookmaker, $analysis->generated_at, $this->timestamp($leg['observed_at'] ?? null));
    }

    public function personalComparison(PersonalBet $bet): ?array
    {
        $snapshot = $bet->recommendation_snapshot;
        if ($bet->type !== 'individual' || $bet->odds === null || $bet->price_recorded_at === null) {
            return null;
        }
        $custom = $bet->custom_parlay_snapshot;
        if ($custom !== null) {
            if (count($custom['legs'] ?? []) !== 1) {
                return null;
            }
            $leg = $custom['legs'][0];
            $snapshot = ['league' => $leg['league'] ?? null, 'game_id' => $leg['match_id'] ?? null, 'kickoff_at' => data_get($leg, 'match.kickoff_at'), 'selections' => [$leg]];
        } elseif ($snapshot === null || ($bet->nfl_pick_id === null && $bet->football_pick_id === null)) {
            return null;
        }
        if (($snapshot['mode'] ?? null) === 'retrospective') {
            return ['status' => 'retrospective', 'reason' => 'La recomendación se publicó retrospectivamente.', 'clv' => null];
        }
        $league = $snapshot['league'] ?? null;
        $id = $snapshot['game_id'] ?? null;
        if (! in_array($league, ['nfl', 'football'], true) || ! is_numeric($id) || (int) $id < 1) {
            return null;
        }
        $key = $league.'|'.$id;
        $match = $this->personalMatches[$key] ??= $league === 'nfl' ? NflGame::find($id) : FootballFixture::where('league_id', config('pixelstats.football.league'))->find($id);
        if ($match === null || ! $this->timestamp($snapshot['kickoff_at'] ?? null)?->eq($match->kickoff_at)
            || $bet->bet_date->toDateString() > $match->kickoff_at->setTimezone($bet->bet_timezone ?: 'UTC')->toDateString()) {
            return ['status' => 'unavailable', 'reason' => 'La fecha de apuesta o el encuentro no es comparable.', 'clv' => null];
        }
        if ($custom === null) {
            $analysis = $bet->nflPick?->gameAnalysis ?? $bet->footballPick?->footballAnalysis;
            if ($analysis === null || MatchSchedule::reviewReason($match, MatchSchedule::originalKickoff($analysis)) !== null) {
                return ['status' => 'unavailable', 'reason' => 'La hora original de la recomendación no es comparable.', 'clv' => null];
            }
        }
        $leg = $snapshot['selections'][0] ?? [];
        $book = $bet->placed_bookmaker ?: ($leg['bookmaker'] ?? $snapshot['bookmaker'] ?? '');
        if (! filled($book)) {
            return null;
        }
        $result = $this->compare($match, $leg, (float) $bet->odds, $book, $bet->price_recorded_at, $bet->price_recorded_at);

        return [...$result, 'bookmaker_basis' => $bet->placed_bookmaker ? 'placed' : ($custom !== null ? 'catalog' : 'recommendation')];
    }

    public function summarize(iterable $comparisons): array
    {
        $eligible = collect($comparisons)->filter(fn ($comparison): bool => is_array($comparison) && $comparison['status'] === 'available' && is_numeric($comparison['clv'] ?? null) && is_finite((float) $comparison['clv']));

        return ['clv_count' => $eligible->count(), 'clv_average' => $eligible->isEmpty() ? null : round($eligible->avg('clv'), 2),
            'clv_positive' => $eligible->filter(fn (array $comparison): bool => $comparison['clv'] > 0)->count()];
    }

    public function catalog(NflGame|FootballFixture $match): array
    {
        $ids = $this->queryOffers($match)->selectRaw('MAX(o.id) AS id')->groupBy('o.selection_key');

        return DB::table('odds_observations')->whereIn('id', $ids)->orderBy('market')->orderBy('player_name')->orderBy('selection')->orderBy('line')
            ->get(['selection_key', 'market', 'selection', 'line', 'team_side', 'player_name'])->map(fn ($row): array => [
                'id' => $row->selection_key, 'market' => $row->market, 'selection' => $row->selection,
                'line' => $row->line !== null ? (float) $row->line : null, 'team_side' => $row->team_side, 'player_name' => $row->player_name,
            ])->all();
    }

    public function series(NflGame|FootballFixture $match, string $selectionKey): array
    {
        $rows = $this->queryOffers($match)->where('o.selection_key', $selectionKey)->orderBy('o.observed_at')->orderBy('c.received_at')
            ->get(['o.bookmaker', 'o.bookmaker_key', 'o.odds', 'o.observed_at', 'c.received_at', 'c.origin']);
        $latestCapture = $this->latestCapture($match);
        $closing = $this->hasClose($match) ? $this->closingCapture($match) : null;
        $available = $latestCapture ? DB::table('odds_observations')->where('capture_id', $latestCapture->id)->where('selection_key', $selectionKey)->pluck('bookmaker_key')->unique()->all() : [];
        $closingPrices = [];
        if ($closing !== null) {
            $fresh = $match->kickoff_at->subHours($this->freshHours($match))->utc()->toDateTimeString();
            $closingRows = DB::table('odds_observations')->where('capture_id', $closing->id)->where('selection_key', $selectionKey)->where('observed_at', '>=', $fresh)
                ->where('observed_at', '<', $match->kickoff_at->utc()->toDateTimeString())->where('observed_at', '<=', $closing->received_at)->where('odds', '>', 1)->get();
            foreach ($closingRows->groupBy('bookmaker_key') as $book => $offers) {
                $latest = $offers->where('observed_at', $offers->max('observed_at'));
                if ($latest->pluck('odds')->unique()->count() === 1 && $latest->pluck('player_id')->filter()->unique()->count() <= 1 && $latest->pluck('team_side')->filter()->unique()->count() <= 1) {
                    $closingPrices[$book] = (float) $latest->first()->odds;
                }
            }
        }

        return [
            'series' => $rows->groupBy('bookmaker_key')->map(function (Collection $offers, string $book) use ($available, $closingPrices): array {
                $points = $offers->unique(fn ($row): string => $row->observed_at.'|'.$row->odds)->values();
                $first = $points->first();
                $last = $points->last();
                $firstOdds = $points->where('observed_at', $first->observed_at)->count() === 1 ? (float) $first->odds : null;
                $lastOdds = $points->where('observed_at', $last->observed_at)->count() === 1 ? (float) $last->odds : null;

                return [
                    'id' => $book, 'bookmaker' => $last->bookmaker, 'first_odds' => $firstOdds,
                    'last_odds' => $lastOdds, 'last_observed_at' => CarbonImmutable::parse($last->observed_at, 'UTC')->toIso8601String(),
                    'movement' => $firstOdds !== null && $lastOdds !== null ? round(($lastOdds / $firstOdds - 1) * 100, 2) : null,
                    'in_latest_capture' => in_array($book, $available, true), 'closing_odds' => $closingPrices[$book] ?? null,
                    'points' => $points->map(fn ($row): array => ['time' => CarbonImmutable::parse($row->observed_at, 'UTC')->toIso8601String(),
                        'received_at' => CarbonImmutable::parse($row->received_at, 'UTC')->toIso8601String(), 'odds' => (float) $row->odds, 'origin' => $row->origin])->all(),
                ];
            })->sortByDesc('last_odds')->values()->all(),
            'latest_received_at' => $latestCapture ? CarbonImmutable::parse($latestCapture->received_at, 'UTC')->toIso8601String() : null,
            'closing_received_at' => $closing ? CarbonImmutable::parse($closing->received_at, 'UTC')->toIso8601String() : null,
        ];
    }
}
