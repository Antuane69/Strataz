<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\FootballTeam;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FootballDataService
{
    public function __construct(private ProviderClient $providers, private FootballMarketService $markets) {}

    public function syncDate(string $date, ?int $cacheMinutes = null, bool $scheduled = false): array
    {
        $day = CarbonImmutable::parse($date, 'UTC')->startOfDay();
        $today = now('UTC')->startOfDay();
        if ($day->lt($today->copy()->subDay()) || $day->gt($today->copy()->addDay())) {
            return ['error' => null, 'fetched_at' => null];
        }

        $active = FootballFixture::where('kickoff_at', '>=', $day)->where('kickoff_at', '<', $day->addDay())
            ->where('kickoff_at', '<=', now()->addMinutes(30))->whereNotIn('status', ['FT', 'CANC', 'PST'])->exists();
        $result = $this->providers->football('fixtures', ['date' => $date], $cacheMinutes ?? ($active ? 15 : config('pixelstats.calendar_minutes')), purpose: $scheduled ? 'calendar' : 'detail');
        if ($result['error'] === null) {
            foreach ($result['data'] as $row) {
                if ($this->valid($row)) {
                    $this->store($row, $result['fetched_at']);
                }
            }
        }

        return $result;
    }

    private function valid(array $row): bool
    {
        return (int) data_get($row, 'league.id') === (int) config('pixelstats.football.league')
            && is_numeric(data_get($row, 'league.season')) && is_numeric(data_get($row, 'fixture.id'))
            && is_numeric(data_get($row, 'fixture.timestamp')) && is_string(data_get($row, 'fixture.status.short'))
            && is_numeric(data_get($row, 'teams.home.id')) && is_numeric(data_get($row, 'teams.away.id'))
            && is_string(data_get($row, 'teams.home.name')) && is_string(data_get($row, 'teams.away.name'));
    }

    private function team(array $row): FootballTeam
    {
        FootballTeam::upsert([['external_id' => $row['id'], 'name' => $row['name'], 'logo' => $row['logo'] ?? null]], ['external_id'], ['name', 'logo']);

        return FootballTeam::where('external_id', $row['id'])->firstOrFail();
    }

    private function store(array $row, string $fetchedAt): void
    {
        $updated = CarbonImmutable::parse($fetchedAt)->utc();
        DB::transaction(function () use ($row, $updated): void {
            $fixture = FootballFixture::where('external_id', data_get($row, 'fixture.id'))->lockForUpdate()->first();
            if ($fixture && ($fixture->finalized_at !== null || $fixture->calendar_updated_at->gt($updated))) {
                return;
            }

            $home = $this->team($row['teams']['home']);
            $away = $this->team($row['teams']['away']);
            $status = data_get($row, 'fixture.status.short');
            $goals = $status === 'FT' && is_numeric(data_get($row, 'score.fulltime.home')) && is_numeric(data_get($row, 'score.fulltime.away'))
                ? $row['score']['fulltime'] : ($row['goals'] ?? []);
            $attributes = [
                'league_id' => (int) $row['league']['id'], 'season' => (int) $row['league']['season'],
                'home_team_id' => $home->id, 'away_team_id' => $away->id,
                'kickoff_at' => CarbonImmutable::createFromTimestampUTC($row['fixture']['timestamp']),
                'week' => data_get($row, 'league.round'), 'status' => $status, 'status_label' => data_get($row, 'fixture.status.long'),
                'venue' => data_get($row, 'fixture.venue.name'), 'city' => data_get($row, 'fixture.venue.city'),
                'scores' => ['home' => ['total' => $goals['home'] ?? null], 'away' => ['total' => $goals['away'] ?? null]],
                'calendar_updated_at' => $updated,
            ];
            if ($fixture) {
                if (($oldDetail = MatchSchedule::preserveOddsKickoff($fixture, $attributes['kickoff_at'])) !== null) {
                    $attributes['detail'] = $oldDetail;
                    $attributes['next_refresh_at'] = null;
                }
                $fixture->update($attributes);
            } else {
                FootballFixture::upsert([['external_id' => $row['fixture']['id'], ...$attributes, 'scores' => json_encode($attributes['scores'])]], ['external_id'], array_keys($attributes));
            }
        }, 3);
    }

    /** @return array{detail: array, status: string, snapshot: ?array} */
    public function refresh(FootballFixture $fixture, bool $force = false, bool $correction = false): array
    {
        $detail = $fixture->detail ?? [];
        $warnings = $detail['warnings'] ?? [];
        $updates = $detail['updates'] ?? [];
        $final = $fixture->isFinal() || (! $fixture->isPregame() && $fixture->kickoff_at->lte(now()->subHours(3)));
        $result = $this->providers->football('fixtures', ['id' => $fixture->external_id], $fixture->isPregame() ? 30 : 15, $force || $final, $final ? 'closing' : 'detail');
        $row = collect($result['data'])->first(fn (array $row): bool => $this->valid($row) && (int) data_get($row, 'fixture.id') === (int) $fixture->external_id);

        if ($result['error'] !== null || ! $row) {
            $detail['warnings']['fixture'] = $result['error'] ?? 'El partido no está disponible.';

            return ['detail' => $detail, 'status' => 'error', 'snapshot' => null];
        }

        if ($correction) {
            $fixture = clone $fixture;
            $fixture->loadMissing('homeTeam', 'awayTeam');
            if ((int) data_get($row, 'teams.home.id') !== $fixture->homeTeam->external_id
                || (int) data_get($row, 'teams.away.id') !== $fixture->awayTeam->external_id
                || (int) data_get($row, 'fixture.timestamp') !== $fixture->kickoff_at->timestamp) {
                return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
            }
            $fixture->fill(['status' => data_get($row, 'fixture.status.short'), 'scores' => [
                'home' => ['total' => data_get($row, 'score.fulltime.home')], 'away' => ['total' => data_get($row, 'score.fulltime.away')],
            ]]);
            unset($detail['custom_market_evidence'], $detail['game_stats'], $detail['events'], $detail['lineups']);
            if (! $fixture->isFinal()) {
                return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
            }
        } else {
            $this->store($row, $result['fetched_at']);
            $fixture->refresh()->loadMissing('homeTeam', 'awayTeam');
            $detail = $fixture->detail ?? [];
            $warnings = $detail['warnings'] ?? [];
            $updates = $detail['updates'] ?? [];
        }
        unset($warnings['fixture']);
        $updates['fixture'] = $result['fetched_at'];

        $home = $fixture->homeTeam->external_id;
        $away = $fixture->awayTeam->external_id;
        if ($correction && $fixture->status === 'FT') {
            $teams = collect($row['statistics'] ?? [])->keyBy('team.id');
            $missing = collect([$home, $away])->contains(function ($id) use ($teams): bool {
                $values = collect(data_get($teams->get($id), 'statistics', []))->pluck('value', 'type');

                return collect(['Total Shots', 'Shots on Goal', 'Corner Kicks'])->contains(fn (string $type): bool => ! is_numeric($values->get($type)));
            });
            if ($missing) {
                $statistics = $this->providers->football('fixtures/statistics', ['fixture' => $fixture->external_id], 0, true, 'closing');
                $teams = collect($statistics['data'])->keyBy('team.id');
                if ($statistics['error'] !== null || empty(data_get($teams->get($home), 'statistics')) || empty(data_get($teams->get($away), 'statistics'))) {
                    return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
                }
                $row['statistics'] = $this->mergeTeamStatistics($row['statistics'] ?? [], $statistics['data']);
            }
        }
        $stats = $this->statistics($row['statistics'] ?? [], $home, $away);
        if ($stats !== []) {
            $detail['game_stats'] = $stats;
        }
        if (isset($row['events'])) {
            $detail['events'] = collect($row['events'])->map(fn (array $event): array => [
                'minute' => data_get($event, 'time.elapsed'), 'extra' => data_get($event, 'time.extra'),
                'team' => data_get($event, 'team.name'), 'player' => data_get($event, 'player.name'),
                'assist' => data_get($event, 'assist.name'), 'type' => $event['type'] ?? null, 'description' => $event['detail'] ?? null,
            ])->all();
        }
        if (! empty($row['lineups'])) {
            $detail['lineups'] = collect($row['lineups'])->mapWithKeys(fn (array $lineup): array => [
                data_get($lineup, 'team.id') == $home ? 'home' : 'away' => [
                    'formation' => $lineup['formation'] ?? null, 'coach' => data_get($lineup, 'coach.name'),
                    'players' => collect($lineup['startXI'] ?? [])->map(fn (array $player): array => [
                        'name' => data_get($player, 'player.name'), 'number' => data_get($player, 'player.number'), 'position' => data_get($player, 'player.pos'),
                    ])->all(),
                ],
            ])->all();
        }

        if ($fixture->isPregame()) {
            $odds = $this->providers->football('odds', ['fixture' => $fixture->external_id], 180, $force || ! MatchSchedule::detailOddsCurrent($fixture, $detail));
            $quotes = $odds['error'] === null ? $this->odds($odds['data'], $fixture, $row['lineups'] ?? [], $odds['fetched_at']) : [];
            if ($odds['error'] === null && $quotes !== []) {
                $detail['odds'] = ['markets' => $quotes, 'player' => []];
                $updates['odds'] = $odds['fetched_at'];
                $updates['odds_kickoff_at'] = $fixture->kickoff_at->utc()->toIso8601String();
                unset($warnings['odds']);
            } elseif ($odds['error'] !== null) {
                $warnings['odds'] = $odds['error'];
            }
            $injuries = $this->providers->football('injuries', ['fixture' => $fixture->external_id], 240, $force);
            if ($injuries['error'] === null) {
                $detail['injuries'] = ['home' => [], 'away' => []];
                foreach ($injuries['data'] as $injury) {
                    $team = data_get($injury, 'team.id');
                    if (in_array((int) $team, [(int) $home, (int) $away], true)) {
                        $detail['injuries'][$team == $home ? 'home' : 'away'][] = [
                            'name' => data_get($injury, 'player.name'), 'status' => data_get($injury, 'player.type'),
                            'description' => data_get($injury, 'player.reason'),
                        ];
                    }
                }
                $updates['injuries'] = $injuries['fetched_at'];
                unset($warnings['injuries']);
            } else {
                $warnings['injuries'] = $injuries['error'];
            }
        }

        if (! $correction) {
            $detail['recent'] = ['home' => $this->history($fixture, $home), 'away' => $this->history($fixture, $away)];
            $detail['h2h'] = $this->history($fixture, $home, $away);
        }
        $detail['updates'] = $updates;
        $detail['warnings'] = $warnings;

        if ($fixture->isFinal()) {
            $custom = app(CustomParlayMarketDataService::class);
            $customLegs = $fixture->status === 'FT' ? $custom->selections($fixture, $correction) : [];
            $customPlayers = array_values(array_filter($customLegs, fn (array $leg): bool => str_starts_with($leg['market'], 'player_')));
            $needsPlayers = $fixture->status === 'FT' && FootballPick::whereHas('footballAnalysis', fn ($query) => $query->where('football_fixture_id', $fixture->id))
                ->when(! $correction, fn ($query) => $query->whereIn('result', ['pending', 'unresolved', 'retrospective']))->get(['market', 'legs'])
                ->contains(fn (FootballPick $pick): bool => str_starts_with($pick->market, 'player_')
                    || collect($pick->legs ?? [])->contains(fn (array $leg): bool => str_starts_with($leg['market'] ?? '', 'player_')));
            if (($correction && $fixture->status === 'FT' && ($needsPlayers || $customPlayers !== [] || ! empty($fixture->final_snapshot['fixture']['players'])))
                || ($needsPlayers && ! $this->hasPlayerStatistics($row['players'] ?? [], $home, $away))
                || ($customPlayers !== [] && (! $this->hasPlayerStatistics($row['players'] ?? [], $home, $away) || $custom->missing($fixture, $customPlayers, $row) !== []))) {
                $players = $this->providers->football('fixtures/players', ['fixture' => $fixture->external_id], 15, $force, 'closing');
                if ($players['error'] === null && $this->hasPlayerStatistics($players['data'], $home, $away)) {
                    $row['players'] = $correction ? $this->mergePlayerStatistics($players['data'], $row['players'] ?? []) : $this->mergePlayerStatistics($row['players'] ?? [], $players['data']);
                } elseif ($correction) {
                    return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
                }
            }
            $score = $row['score']['fulltime'] ?? [];
            $goalEvents = collect($row['events'] ?? [])->filter(fn (array $event): bool => ($event['type'] ?? null) === 'Goal' && ($event['detail'] ?? null) !== 'Missed Penalty')->count();
            $complete = ($fixture->status === 'CANC' && data_get($row, 'fixture.status.short') === 'CANC') || ($fixture->status === 'FT'
                && data_get($row, 'fixture.status.short') === 'FT'
                && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null)
                && data_get($fixture->scores, 'home.total') == $score['home']
                && data_get($fixture->scores, 'away.total') == $score['away']
                && count($row['statistics'] ?? []) >= 2 && count($row['lineups'] ?? []) >= 2
                && (! $needsPlayers || $this->hasPlayerStatistics($row['players'] ?? [], $home, $away))
                && isset($row['events']) && $goalEvents === (int) $score['home'] + (int) $score['away']);
            if ($complete) {
                unset($detail['warnings']['final']);
                $detail = $custom->deferMissing($fixture, $customLegs, $row, $detail);

                return ['detail' => $detail, 'status' => 'ready', 'snapshot' => ['fixture' => $row, 'detail' => $detail, 'confirmed_at' => $result['fetched_at']]];
            }

            $detail['warnings']['final'] = 'Los datos finales todavía están incompletos.';
        }

        return ['detail' => $detail, 'status' => $detail['warnings'] ? 'partial' : 'ready', 'snapshot' => null];
    }

    private function hasPlayerStatistics(array $teams, int $home, int $away): bool
    {
        $available = collect($teams)->filter(fn (array $team): bool => ! empty($team['players']))
            ->map(fn (array $team): int => (int) data_get($team, 'team.id'))->all();

        return in_array($home, $available, true) && in_array($away, $available, true);
    }

    private function mergeTeamStatistics(array $initial, array $additional): array
    {
        $teams = collect($initial)->keyBy('team.id');
        foreach ($additional as $team) {
            $id = data_get($team, 'team.id');
            $values = collect(data_get($teams->get($id), 'statistics', []))->keyBy('type');
            foreach ($team['statistics'] ?? [] as $statistic) {
                $values->put($statistic['type'], $statistic);
            }
            $teams->put($id, [...$team, 'statistics' => $values->values()->all()]);
        }

        return $teams->values()->all();
    }

    private function mergePlayerStatistics(array $existing, array $additional): array
    {
        $teams = collect($existing)->keyBy('team.id')->all();
        foreach ($additional as $team) {
            $id = data_get($team, 'team.id');
            $players = collect($teams[$id]['players'] ?? [])->keyBy('player.id')->all();
            foreach ($team['players'] ?? [] as $player) {
                $playerId = data_get($player, 'player.id');
                $players[$playerId] = $this->fillMissing($players[$playerId] ?? [], $player);
            }
            $teams[$id] = [...($teams[$id] ?? $team), 'players' => array_values($players)];
        }

        return array_values($teams);
    }

    private function fillMissing(array $existing, array $additional): array
    {
        foreach ($additional as $key => $value) {
            if (! isset($existing[$key])) {
                $existing[$key] = $value;
            } elseif (is_array($existing[$key]) && is_array($value)) {
                $existing[$key] = $this->fillMissing($existing[$key], $value);
            }
        }

        return $existing;
    }

    public function recoverHistoricalOdds(FootballFixture $fixture): void
    {
        if (! $fixture->isFinal() || $fixture->kickoff_at->lt(now()->subDays(7))) {
            return;
        }

        $result = $this->providers->football('odds', ['fixture' => $fixture->external_id], 180, true);
        $quotes = $result['error'] === null ? $this->odds($result['data'], $fixture, [], $result['fetched_at']) : [];
        if ($quotes === []) {
            return;
        }

        $detail = $fixture->detail ?? [];
        $detail['odds'] = ['markets' => $quotes, 'player' => []];
        $detail['updates']['odds'] = $result['fetched_at'];
        $detail['updates']['odds_kickoff_at'] = $fixture->kickoff_at->utc()->toIso8601String();
        unset($detail['warnings']['odds']);

        $snapshot = $fixture->final_snapshot;
        if (is_array($snapshot)) {
            $snapshot['detail'] = $detail;
        }

        $fixture->update(['detail' => $detail, 'final_snapshot' => $snapshot]);
    }

    private function history(FootballFixture $fixture, int $team, ?int $opponent = null): array
    {
        $teamId = $fixture->homeTeam->external_id == $team ? $fixture->home_team_id : $fixture->away_team_id;
        $opponentId = $opponent === null ? null : ($fixture->homeTeam->external_id == $opponent ? $fixture->home_team_id : $fixture->away_team_id);

        return FootballFixture::with(['homeTeam', 'awayTeam'])->where('league_id', $fixture->league_id)
            ->where('status', 'FT')->where('kickoff_at', '<', $fixture->kickoff_at)
            ->where(fn ($query) => $query->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId))
            ->when($opponentId, fn ($query) => $query->where(fn ($match) => $match->where('home_team_id', $opponentId)->orWhere('away_team_id', $opponentId)))
            ->orderByDesc('kickoff_at')->limit(5)->get()
            ->filter(fn (FootballFixture $match): bool => is_numeric(data_get($match->scores, 'home.total')) && is_numeric(data_get($match->scores, 'away.total')))
            ->map(fn (FootballFixture $match): array => [
                'id' => $match->id, 'kickoff_at' => $match->kickoff_at->toIso8601String(), 'season' => $match->season,
                'home_id' => $match->homeTeam->external_id, 'away_id' => $match->awayTeam->external_id,
                'home' => $match->homeTeam->name, 'away' => $match->awayTeam->name,
                'home_score' => data_get($match->scores, 'home.total'), 'away_score' => data_get($match->scores, 'away.total'),
                'stage' => 'Premier League',
            ])->values()->all();
    }

    private function statistics(array $rows, int $home, int $away): array
    {
        $labels = ['Shots on Goal' => 'Tiros a puerta', 'Total Shots' => 'Tiros totales', 'Ball Possession' => 'Posesión', 'Corner Kicks' => 'Tiros de esquina', 'Total passes' => 'Pases totales', 'Passes %' => 'Precisión de pases', 'Fouls' => 'Faltas', 'Yellow Cards' => 'Tarjetas amarillas', 'Red Cards' => 'Tarjetas rojas', 'expected_goals' => 'Goles esperados (xG)', 'Goalkeeper Saves' => 'Atajadas'];
        $teams = collect($rows)->keyBy('team.id');
        $left = collect(data_get($teams->get($home), 'statistics', []))->pluck('value', 'type');
        $right = collect(data_get($teams->get($away), 'statistics', []))->pluck('value', 'type');

        return collect($labels)->map(fn (string $label, string $type): array => ['label' => $label, 'home' => $left->get($type), 'away' => $right->get($type)])
            ->filter(fn (array $stat): bool => $stat['home'] !== null || $stat['away'] !== null)->values()->all();
    }

    public function odds(array $rows, FootballFixture $fixture, array $lineups = [], ?string $receivedAt = null): array
    {
        $quotes = [];
        $offers = [];
        foreach ($rows as $row) {
            if ((int) data_get($row, 'fixture.id') !== (int) $fixture->external_id || ! filled($row['update'] ?? null)) {
                continue;
            }
            try {
                $observed = CarbonImmutable::parse($row['update']);
            } catch (\Exception) {
                continue;
            }
            $cutoff = $fixture->isPregame() ? CarbonImmutable::now() : $fixture->kickoff_at;
            if ($observed->gte($fixture->kickoff_at) || $observed->gt($cutoff) || $observed->lt($cutoff->subDays(3))) {
                continue;
            }
            foreach ($row['bookmakers'] ?? [] as $bookmaker) {
                if (! filled($bookmaker['name'] ?? null)) {
                    continue;
                }
                foreach ($bookmaker['bets'] ?? [] as $bet) {
                    foreach ($bet['values'] ?? [] as $value) {
                        if (! is_numeric($value['odd'] ?? null) || $value['odd'] <= 1) {
                            continue;
                        }
                        $leg = $this->markets->parse((string) ($bet['name'] ?? ''), (string) ($value['value'] ?? ''));
                        if ($leg === null) {
                            continue;
                        }
                        if ($lineups !== [] && isset($leg['player_name'])) {
                            $fixture->loadMissing('homeTeam', 'awayTeam');
                            $leg = $this->markets->bindPlayer($leg, $lineups, $fixture->homeTeam->external_id, $fixture->awayTeam->external_id);
                        }
                        $id = $this->markets->fingerprint($leg);
                        $offer = ['id' => $id, ...$leg, 'odds' => (float) $value['odd'], 'bookmaker' => $bookmaker['name'], 'bookmaker_id' => $bookmaker['id'] ?? null, 'observed_at' => $observed->toIso8601String()];
                        $offers[] = $offer;
                        if (! isset($quotes[$id]) || $value['odd'] > $quotes[$id]['odds']
                            || ((float) $value['odd'] === $quotes[$id]['odds'] && isset($leg['team_side']) && ! isset($quotes[$id]['team_side']))) {
                            $quotes[$id] = $offer;
                        }
                    }
                }
            }
        }

        if ($receivedAt !== null) {
            app(OddsHistoryService::class)->record($fixture, $offers, $receivedAt);
        }

        return array_values($quotes);
    }
}
