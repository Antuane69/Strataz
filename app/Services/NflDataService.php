<?php

namespace App\Services;

use App\Models\NflGame;
use App\Models\NflTeam;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class NflDataService
{
    public function __construct(private ProviderClient $providers, private MarketEstimateService $estimates, private MarketRankingService $ranking) {}

    public function syncDate(string $date, ?int $cacheMinutes = null): array
    {
        $day = CarbonImmutable::parse($date, 'UTC')->startOfDay();
        $window = config('strataz.sports.date_window');
        if ($day->lt(now('UTC')->startOfDay()->subDays($window)) || $day->gt(now('UTC')->startOfDay()->addDays($window))) {
            return ['error' => null, 'fetched_at' => null];
        }

        $active = NflGame::whereBetween('kickoff_at', [$day, $day->endOfDay()])
            ->whereNotIn('status', ['FT', 'AOT', 'CANC', 'ABD'])
            ->where('kickoff_at', '<=', now()->addHours(2))->exists();
        $minutes = $cacheMinutes ?? ($active ? config('strataz.live_minutes') : config('strataz.calendar_minutes'));

        $result = $this->providers->sports('games', [
            'league' => config('strataz.sports.league'), 'date' => $date,
        ], $minutes);

        if ($result['error'] === null) {
            $this->storeGames($result['data'], $result['fetched_at']);
        }

        return ['error' => $result['error'], 'fetched_at' => $result['error'] === null ? $result['fetched_at'] : null];
    }

    public function syncSeason(int $season): array
    {
        $result = $this->providers->sports('games', ['league' => config('strataz.sports.league'), 'season' => $season], 1440);

        if ($result['error'] === null) {
            $this->storeGames($result['data'], $result['fetched_at']);
        }

        return ['count' => count($result['data']), 'error' => $result['error']];
    }

    public function storeGames(array $rows, string $fetchedAt): void
    {
        $updated = CarbonImmutable::parse($fetchedAt)->utc();

        foreach ($rows as $row) {
            if (! $this->validGame($row)) {
                continue;
            }

            DB::transaction(function () use ($row, $updated): void {
                $home = $this->storeTeam($row['teams']['home']);
                $away = $this->storeTeam($row['teams']['away']);
                $game = NflGame::query()->where('external_id', $row['game']['id'])->lockForUpdate()->first();
                if ($game && ($game->finalized_at !== null || $game->calendar_updated_at->gte($updated))) {
                    return;
                }

                $attributes = [
                    'home_team_id' => $home->id, 'away_team_id' => $away->id,
                    'season' => (int) $row['league']['season'],
                    'stage' => data_get($row, 'game.stage'), 'week' => data_get($row, 'game.week'),
                    'kickoff_at' => CarbonImmutable::createFromTimestampUTC($row['game']['date']['timestamp']),
                    'status' => (string) data_get($row, 'game.status.short', 'TBD'),
                    'status_label' => data_get($row, 'game.status.long'),
                    'venue' => data_get($row, 'game.venue.name'), 'city' => data_get($row, 'game.venue.city'),
                    'scores' => $row['scores'] ?? null, 'calendar_updated_at' => $updated,
                ];

                if ($game) {
                    $game->update($attributes);
                } else {
                    NflGame::upsert([['external_id' => $row['game']['id'], ...$attributes, 'scores' => json_encode($attributes['scores'])]], ['external_id'], array_keys($attributes));
                }
            }, 3);
        }
    }

    private function validGame(array $row): bool
    {
        return (int) data_get($row, 'league.id') === (int) config('strataz.sports.league')
            && is_numeric(data_get($row, 'league.season'))
            && is_numeric(data_get($row, 'game.id'))
            && is_numeric(data_get($row, 'game.date.timestamp'))
            && is_numeric(data_get($row, 'teams.home.id'))
            && is_numeric(data_get($row, 'teams.away.id'))
            && is_string(data_get($row, 'teams.home.name'))
            && is_string(data_get($row, 'teams.away.name'));
    }

    private function storeTeam(array $team): NflTeam
    {
        NflTeam::upsert([['external_id' => $team['id'], 'name' => $team['name'], 'logo' => $team['logo'] ?? null]], ['external_id'], ['name', 'logo']);

        return NflTeam::where('external_id', $team['id'])->firstOrFail();
    }

    /** @return array{status: string, detail: array, snapshot: ?array} */
    public function finalData(NflGame $game): array
    {
        $detail = $game->detail ?? [];
        $calendar = $this->providers->sports('games', ['id' => $game->external_id], 0, true);
        $row = collect($calendar['data'])->first(fn (array $row): bool => $this->validGame($row) && (int) data_get($row, 'game.id') === $game->external_id);

        if ($calendar['error'] !== null || ! $row) {
            $detail['warnings']['final_calendar'] = $calendar['error'] ?? 'No se recibió el partido solicitado.';

            return ['status' => 'error', 'detail' => $detail, 'snapshot' => null];
        }

        $this->storeGames([$row], $calendar['fetched_at']);
        $game->refresh()->loadMissing('homeTeam', 'awayTeam');
        unset($detail['warnings']['final_calendar']);
        $detail['updates']['final_calendar'] = $calendar['fetched_at'];

        if (! $game->isFinal() || $game->status !== data_get($row, 'game.status.short') || $game->scores != ($row['scores'] ?? null)) {
            $detail['warnings']['final_calendar'] = 'El resultado definitivo todavía no está confirmado.';

            return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
        }

        $statistics = [];
        $events = [];
        if (in_array($game->status, ['FT', 'AOT'], true)) {
            $stats = $this->providers->sports('games/statistics/teams', ['id' => $game->external_id], 0, true);
            $scoring = $this->providers->sports('games/events', ['id' => $game->external_id], 0, true);
            $statistics = $stats['data'];
            $events = $scoring['data'];
            $homeId = $game->homeTeam->external_id;
            $awayId = $game->awayTeam->external_id;
            $finalStats = $this->stats($statistics, $homeId, $awayId);
            $lastScore = collect($events)->pluck('score')->filter(fn ($score): bool => is_array($score) && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null))->last();
            $home = data_get($game->scores, 'home.total');
            $away = data_get($game->scores, 'away.total');

            if ($stats['error'] === null && collect($finalStats)->contains(fn (array $stat): bool => $stat['home'] !== null && $stat['away'] !== null)) {
                $detail['game_stats'] = $finalStats;
                $detail['updates']['game_stats'] = $stats['fetched_at'];
                unset($detail['warnings']['game_stats']);
            } else {
                $detail['warnings']['game_stats'] = $stats['error'] ?? 'Estadísticas finales incompletas.';
            }

            if ($scoring['error'] === null && is_numeric($home) && is_numeric($away)
                && (int) ($lastScore['home'] ?? 0) === (int) $home && (int) ($lastScore['away'] ?? 0) === (int) $away) {
                $detail['scoring'] = $this->scoring($events, $homeId, $awayId);
                $detail['scoring_score'] = $lastScore;
                $detail['scoring_checked_calendar_at'] = $calendar['fetched_at'];
                $detail['updates']['scoring'] = $scoring['fetched_at'];
                unset($detail['warnings']['scoring']);
            } else {
                $detail['warnings']['scoring'] = $scoring['error'] ?? 'Anotaciones finales incompletas.';
            }

            if (isset($detail['warnings']['game_stats']) || isset($detail['warnings']['scoring'])) {
                return ['status' => 'partial', 'detail' => $detail, 'snapshot' => null];
            }
        }

        return ['status' => 'ready', 'detail' => $detail, 'snapshot' => [
            'game' => $row, 'statistics' => $statistics, 'events' => $events, 'detail' => $detail,
            'confirmed_at' => $calendar['fetched_at'],
        ]];
    }

    public function detail(NflGame $game, bool $forceRefresh = false): array
    {
        $game->loadMissing('homeTeam', 'awayTeam');
        $old = $game->detail ?? [];
        $detail = $old;
        $errors = $old['warnings'] ?? [];
        $updates = $old['updates'] ?? [];
        $homeId = $game->homeTeam->external_id;
        $awayId = $game->awayTeam->external_id;
        $pregame = $game->isPregame();
        $active = $game->isLive();
        $near = $game->kickoff_at->lte(now()->addHours(6)) && $pregame;
        $shortInterval = $near ? config('strataz.near_game_minutes') : config('strataz.detail_minutes');

        if (! $pregame) {
            $awaitingFinalStats = $game->isFinal() && $game->kickoff_at->gte(now()->subDays(2)) && empty($old['game_stats']);
            $statsMinutes = $active || $awaitingFinalStats ? config('strataz.live_minutes') : 1440;
            $result = $this->providers->sports('games/statistics/teams', ['id' => $game->external_id], $statsMinutes, $forceRefresh);
            $this->applyResult($detail, $updates, $errors, 'game_stats', $result, fn (array $rows): array => $this->stats($rows, $homeId, $awayId));

            if ($game->isLive() || in_array($game->status, ['FT', 'AOT'], true)) {
                $waitingForEvents = $game->isFinal() && (! isset($old['scoring']) || ! $game->scoringMatchesCalendar());
                $eventMinutes = $game->requiresScoringSync() ? 0 : ($active || $waitingForEvents ? config('strataz.live_minutes') : 1440);
                $events = $this->providers->sports('games/events', ['id' => $game->external_id], $eventMinutes, $forceRefresh);
                $detail['scoring_checked_calendar_at'] = $game->calendar_updated_at->toIso8601String();
                $zeroScore = is_numeric(data_get($game->scores, 'home.total')) && is_numeric(data_get($game->scores, 'away.total'))
                    && (int) data_get($game->scores, 'home.total') === 0 && (int) data_get($game->scores, 'away.total') === 0;
                if ($events['data'] !== [] || $zeroScore || (empty($old['scoring']['home']) && empty($old['scoring']['away'])) || $events['error'] !== null) {
                    $this->applyResult($detail, $updates, $errors, 'scoring', $events, fn (array $rows): array => $this->scoring($rows, $homeId, $awayId));
                    if ($events['error'] === null) {
                        $lastScore = collect($events['data'])->pluck('score')->filter(fn ($score): bool => is_array($score) && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null))->last();
                        $detail['scoring_score'] = $lastScore ? ['home' => (int) $lastScore['home'], 'away' => (int) $lastScore['away']] : null;
                    }
                }
            }
        }

        if ($forceRefresh || $pregame || (int) data_get($detail, 'odds.ranking_version', 0) < 2) {
            $result = $this->providers->sports('odds', ['game' => $game->external_id], $shortInterval, $forceRefresh);
            if ($result['error'] !== null) {
                $errors['odds'] = $result['error'];
            } else {
                $quotes = $this->odds($result['data']);
                if (! empty($quotes['markets']) || ! isset($detail['odds'])) {
                    $detail['odds'] = $quotes;
                    $updates['odds'] = $result['fetched_at'];
                    unset($errors['odds']);
                } else {
                    $detail['odds']['ranking_version'] = 2;
                }
            }
        }

        if ($forceRefresh || $pregame || ! isset($detail['h2h'])) {
            $pair = [$homeId, $awayId];
            sort($pair);
            $result = $this->providers->sports('games', ['h2h' => implode('-', $pair)], 720, $forceRefresh);
            $this->applyResult($detail, $updates, $errors, 'h2h', $result, fn (array $rows): array => $this->history($rows, $game, 10));
        }

        if ($forceRefresh || $pregame || ! isset($detail['recent'])) {
            foreach (['home' => $homeId, 'away' => $awayId] as $side => $teamId) {
                $result = $this->providers->sports('games', ['team' => $teamId, 'league' => config('strataz.sports.league'), 'season' => $game->season], 720, $forceRefresh);
                if ($result['error'] !== null) {
                    $errors['recent_'.$side] = $result['error'];
                }
                $fromProvider = $this->history($result['data'], $game, 5, $teamId);
                $fromLocal = $this->localHistory($game, $side);
                $recent = collect([...$fromProvider, ...$fromLocal])->unique('id')->sortByDesc('kickoff_at')->take(5)->values()->all();
                if ($recent || ! isset($detail['recent'][$side])) {
                    $detail['recent'][$side] = $recent;
                }
                if ($result['error'] === null) {
                    unset($errors['recent_'.$side]);
                    $updates['recent_'.$side] = $result['fetched_at'];
                }
            }

            $result = $this->providers->sports('standings', ['league' => config('strataz.sports.league'), 'season' => $game->season], 720, $forceRefresh);
            $this->applyResult($detail, $updates, $errors, 'standings', $result, function (array $rows) use ($homeId, $awayId): array {
                return ['home' => $this->standing($rows, $homeId), 'away' => $this->standing($rows, $awayId)];
            });
        }

        if ($game->kickoff_at->gte(now()->subDays(2)) && ($forceRefresh || $pregame || ! isset($detail['injuries']))) {
            foreach (['home' => $homeId, 'away' => $awayId] as $side => $teamId) {
                $result = $this->providers->sports('injuries', ['team' => $teamId], $shortInterval, $forceRefresh);
                if ($result['error'] !== null) {
                    $errors['injuries_'.$side] = $result['error'];

                    continue;
                }

                $detail['injuries'][$side] = collect($result['data'])->map(fn (array $row): array => [
                    'name' => data_get($row, 'player.name'), 'status' => $row['status'] ?? null,
                    'description' => $row['description'] ?? null, 'date' => $row['date'] ?? null,
                ])->filter(fn (array $row): bool => filled($row['name']))->values()->all();
                unset($errors['injuries_'.$side]);
                $updates['injuries_'.$side] = $result['fetched_at'];
            }
        }

        $detail['updates'] = $updates;
        $detail['warnings'] = $errors;
        $detail['form'] = [
            'home' => $this->form($detail['recent']['home'] ?? [], $homeId),
            'away' => $this->form($detail['recent']['away'] ?? [], $awayId),
        ];
        if (isset($detail['odds']['markets'])) {
            $baseline = $this->estimates->baseline($game, $detail['recent'] ?? []);
            $detail['odds']['markets'] = array_map(fn (array $quote): array => [
                ...$quote, 'estimate' => $this->estimates->estimate($quote, $baseline),
            ], $detail['odds']['markets']);
        }
        $detail['schema_version'] = 3;

        return $detail;
    }

    public function refreshAllSportsData(NflGame $game): array
    {
        $calendar = $this->syncDate($game->kickoff_at->utc()->toDateString(), 0);
        $game->refresh()->loadMissing('homeTeam', 'awayTeam');
        $detail = $this->detail($game, true);

        if ($calendar['error'] !== null) {
            $detail['warnings']['calendar'] = $calendar['error'];
        } else {
            unset($detail['warnings']['calendar']);
        }

        return $detail;
    }

    public function refreshViewedGame(NflGame $game): array
    {
        $game->loadMissing('homeTeam', 'awayTeam');
        $detail = $game->detail ?? [];
        $errors = $detail['warnings'] ?? [];
        $updates = $detail['updates'] ?? [];
        $minutes = config('strataz.detail_view_minutes');

        $calendar = $this->syncDate($game->kickoff_at->utc()->toDateString(), $minutes);
        if ($calendar['error'] !== null) {
            $errors['calendar'] = $calendar['error'];
        } else {
            unset($errors['calendar']);
        }

        $game->refresh()->loadMissing('homeTeam', 'awayTeam');
        $detail = $game->detail ?? $detail;
        $errors = $detail['warnings'] ?? $errors;
        $updates = $detail['updates'] ?? $updates;
        $homeId = $game->homeTeam->external_id;
        $awayId = $game->awayTeam->external_id;
        $recentFinal = in_array($game->status, ['FT', 'AOT'], true) && $game->kickoff_at->gte(now()->subDays(2));
        $awaitingFinalStats = $recentFinal && empty($detail['game_stats']);

        if ($game->isLive() || $awaitingFinalStats) {
            $stats = $this->providers->sports('games/statistics/teams', ['id' => $game->external_id], $minutes);
            $this->applyResult($detail, $updates, $errors, 'game_stats', $stats, fn (array $rows): array => $this->stats($rows, $homeId, $awayId));
        }

        $waitingForFinalScoring = $recentFinal && ! $game->scoringMatchesCalendar();
        if ($game->isLive() || $waitingForFinalScoring) {
            $events = $this->providers->sports('games/events', ['id' => $game->external_id], $minutes);
            $detail['scoring_checked_calendar_at'] = $game->calendar_updated_at->toIso8601String();
            $zeroScore = is_numeric(data_get($game->scores, 'home.total')) && is_numeric(data_get($game->scores, 'away.total'))
                && (int) data_get($game->scores, 'home.total') === 0 && (int) data_get($game->scores, 'away.total') === 0;
            if ($events['data'] !== [] || $zeroScore || (empty($detail['scoring']['home']) && empty($detail['scoring']['away'])) || $events['error'] !== null) {
                $this->applyResult($detail, $updates, $errors, 'scoring', $events, fn (array $rows): array => $this->scoring($rows, $homeId, $awayId));
                if ($events['error'] === null) {
                    $lastScore = collect($events['data'])->pluck('score')->filter(fn ($score): bool => is_array($score) && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null))->last();
                    $detail['scoring_score'] = $lastScore ? ['home' => (int) $lastScore['home'], 'away' => (int) $lastScore['away']] : null;
                }
            }
        }

        $detail['updates'] = $updates;
        $detail['warnings'] = $errors;

        return $detail;
    }

    public function publicDetail(?array $detail, array $recommended = []): ?array
    {
        if ($detail === null) {
            return null;
        }

        if (isset($detail['odds'])) {
            $markets = $detail['odds']['markets'] ?? [];
            foreach ($recommended as $pick) {
                $leg = data_get($pick, 'legs.0');
                if ($pick['type'] === 'individual' && is_array($leg) && isset($leg['id'], $leg['odds']) && ! in_array($leg['id'], array_column($markets, 'id'), true)) {
                    $markets[] = [...$leg, 'archived' => true];
                }
            }
            $detail['odds']['markets'] = $this->ranking->gameShortlist($markets, 3, $recommended);
            $players = collect($detail['odds']['player'] ?? [])->map(function (array $quote): ?array {
                $market = $this->playerMarketName((string) ($quote['market'] ?? ''));

                return $market === null ? null : [...$quote, 'market' => $market];
            })->filter()->values()->all();
            $detail['odds']['player'] = $this->ranking->playerShortlist($players, 2);
        }
        unset($detail['warnings'], $detail['scoring_checked_calendar_at'], $detail['scoring_score']);

        return $detail;
    }

    private function scoring(array $rows, int $homeId, int $awayId): array
    {
        $events = ['home' => [], 'away' => []];
        $previous = ['home' => 0, 'away' => 0];
        foreach ($rows as $row) {
            $team = (int) data_get($row, 'team.id');
            $side = $team === $homeId ? 'home' : ($team === $awayId ? 'away' : null);
            $comment = (string) ($row['comment'] ?? '');
            $type = strtoupper((string) ($row['type'] ?? ''));
            $kind = match (true) {
                $type === 'TD' => 'TD',
                $type === 'FG' => 'FG',
                in_array($type, ['S', 'SF', 'SAF', 'SAFETY', 'SFTY'], true) || str_contains(strtolower($comment), 'safety') => 'SAF',
                in_array($type, ['PAT', 'XP', 'EXTRA POINT'], true) => 'XP',
                in_array($type, ['2PT', '2P', '2PC', '2-PT'], true) => '2PT',
                default => null,
            };

            $score = $row['score'] ?? [];
            if ($kind !== null && $side !== null) {
                $delta = is_numeric($score[$side] ?? null) ? (int) $score[$side] - $previous[$side] : 0;
                $base = match ($kind) {
                    'TD' => 6, 'FG' => 3, 'SAF', '2PT' => 2, default => 1
                };
                $points = $kind === 'TD' && $delta >= 6 && $delta <= 8 ? $delta : $base;
                $events[$side][] = [
                    'type' => $kind, 'points' => $points, 'player' => data_get($row, 'player.name'),
                    'quarter' => $row['quarter'] ?? null, 'minute' => $row['minute'] ?? null,
                    'comment' => $comment, 'score' => ['home' => $score['home'] ?? null, 'away' => $score['away'] ?? null],
                ];
            }

            foreach (['home', 'away'] as $teamSide) {
                if (is_numeric($score[$teamSide] ?? null)) {
                    $previous[$teamSide] = (int) $score[$teamSide];
                }
            }
        }

        return $events;
    }

    private function applyResult(array &$detail, array &$updates, array &$errors, string $key, array $result, callable $transform): void
    {
        if ($result['error'] !== null) {
            $errors[$key] = $result['error'];

            return;
        }

        $detail[$key] = $transform($result['data']);
        unset($errors[$key]);
        $updates[$key] = $result['fetched_at'];
    }

    private function history(array $rows, NflGame $game, int $limit, ?int $teamId = null): array
    {
        return collect($rows)
            ->filter(fn ($row): bool => is_array($row) && $this->validGame($row)
                && data_get($row, 'game.date.timestamp') < $game->kickoff_at->timestamp
                && in_array(data_get($row, 'game.status.short'), ['FT', 'AOT'], true)
                && is_numeric(data_get($row, 'scores.home.total')) && is_numeric(data_get($row, 'scores.away.total'))
                && ($teamId === null || in_array($teamId, [(int) data_get($row, 'teams.home.id'), (int) data_get($row, 'teams.away.id')], true)))
            ->sortByDesc('game.date.timestamp')->take($limit)
            ->map(fn (array $row): array => [
                'id' => (int) data_get($row, 'game.id'), 'season' => (int) data_get($row, 'league.season'),
                'kickoff_at' => CarbonImmutable::createFromTimestampUTC(data_get($row, 'game.date.timestamp'))->toIso8601String(),
                'home_id' => (int) data_get($row, 'teams.home.id'), 'away_id' => (int) data_get($row, 'teams.away.id'),
                'home' => data_get($row, 'teams.home.name'), 'away' => data_get($row, 'teams.away.name'),
                'home_score' => (int) data_get($row, 'scores.home.total'), 'away_score' => (int) data_get($row, 'scores.away.total'),
                'stage' => data_get($row, 'game.stage'),
            ])->values()->all();
    }

    private function localHistory(NflGame $game, string $side): array
    {
        $team = $side === 'home' ? $game->homeTeam : $game->awayTeam;

        return NflGame::with(['homeTeam', 'awayTeam'])->where('season', $game->season)
            ->where('kickoff_at', '<', $game->kickoff_at)->whereIn('status', ['FT', 'AOT'])
            ->where(fn ($query) => $query->where('home_team_id', $team->id)->orWhere('away_team_id', $team->id))
            ->latest('kickoff_at')->limit(5)->get()
            ->filter(fn (NflGame $row): bool => is_numeric(data_get($row->scores, 'home.total')) && is_numeric(data_get($row->scores, 'away.total')))
            ->map(fn (NflGame $row): array => [
                'id' => $row->external_id, 'season' => $row->season, 'kickoff_at' => $row->kickoff_at->toIso8601String(),
                'home_id' => $row->homeTeam->external_id, 'away_id' => $row->awayTeam->external_id,
                'home' => $row->homeTeam->name, 'away' => $row->awayTeam->name,
                'home_score' => data_get($row->scores, 'home.total'), 'away_score' => data_get($row->scores, 'away.total'),
                'stage' => $row->stage,
            ])->values()->all();
    }

    private function form(array $rows, int $team): array
    {
        $for = [];
        $against = [];
        $results = [];
        foreach ($rows as $row) {
            $home = $row['home_id'] === $team;
            $points = $home ? $row['home_score'] : $row['away_score'];
            $opponent = $home ? $row['away_score'] : $row['home_score'];
            $for[] = $points;
            $against[] = $opponent;
            $results[] = $points > $opponent ? 'W' : ($points === $opponent ? 'T' : 'L');
        }

        return [
            'sample' => count($rows), 'results' => $results,
            'points_for' => $for ? round(array_sum($for) / count($for), 1) : null,
            'points_against' => $against ? round(array_sum($against) / count($against), 1) : null,
        ];
    }

    private function standing(array $rows, int $team): ?array
    {
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            if ((int) data_get($row, 'team.id') === $team) {
                return [
                    'position' => $row['position'] ?? null, 'group' => $row['group'] ?? null,
                    'won' => data_get($row, 'won.total', $row['won'] ?? null),
                    'lost' => data_get($row, 'lost.total', $row['lost'] ?? null),
                    'ties' => data_get($row, 'ties.total', $row['ties'] ?? null),
                ];
            }
            $nested = $this->standing($row, $team);
            if ($nested !== null) {
                return $nested;
            }
        }

        return null;
    }

    private function stats(array $rows, int $home, int $away): array
    {
        $teams = collect($rows)->keyBy('team.id');
        $labels = [
            'yards.total' => 'Yardas totales', 'passing.total' => 'Yardas aéreas',
            'rushings.total' => 'Yardas terrestres', 'yards.yards_per_play' => 'Yardas por jugada',
            'first_downs.total' => 'Primeros downs', 'first_downs.third_down_efficiency' => 'Eficiencia tercer down',
            'red_zone.made_att' => 'Zona roja (éxitos/intentos)', 'turnovers.total' => 'Pérdidas de balón',
            'passing.comp_att' => 'Pases completos/intentos', 'sacks.total' => 'Capturas',
            'posession.total' => 'Posesión', 'penalties.total' => 'Penalizaciones',
        ];

        $stats = [];
        foreach ($labels as $path => $label) {
            $left = data_get($teams->get($home), 'statistics.'.$path);
            $right = data_get($teams->get($away), 'statistics.'.$path);
            if ($left !== null || $right !== null) {
                $stats[] = ['label' => $label, 'home' => $left, 'away' => $right];
            }
        }

        return $stats;
    }

    public function odds(array $rows): array
    {
        $markets = [];
        $player = [];
        $probabilities = [];
        foreach ($rows as $row) {
            if (! isset($row['update'])) {
                continue;
            }
            foreach ($row['bookmakers'] ?? [] as $book) {
                foreach ($book['bets'] ?? [] as $bet) {
                    $pairs = [];
                    $name = (string) ($bet['name'] ?? '');
                    $market = match ($name) {
                        'Home/Away' => 'moneyline', 'Asian Handicap' => 'spread', 'Over/Under' => 'total',
                        default => null,
                    };
                    $playerMarket = $market === null ? $this->playerMarketName($name) : null;
                    foreach ($bet['values'] ?? [] as $value) {
                        if (! is_numeric($value['odd'] ?? null) || (float) $value['odd'] <= 1) {
                            continue;
                        }
                        $quote = [
                            'odds' => (float) $value['odd'], 'bookmaker' => (string) ($book['name'] ?? ''),
                            'observed_at' => $row['update'],
                        ];
                        $label = (string) ($value['value'] ?? '');
                        if ($market === null) {
                            if ($playerMarket !== null) {
                                $id = hash('sha256', $playerMarket.'|'.$label);
                                if (! isset($player[$id]) || $player[$id]['odds'] < $quote['odds']) {
                                    $player[$id] = ['id' => $id, 'market' => $playerMarket, 'selection' => $label, ...$quote];
                                }
                                if (preg_match('/^(.+?)\s*-\s*(Over|Under)\s+(\d+(?:\.\d+)?)$/i', $label, $parts)) {
                                    $pairs[$parts[1].'|'.(float) $parts[3]][strtolower($parts[2])] = ['id' => $id, 'odds' => $quote['odds']];
                                }
                            }

                            continue;
                        }

                        $pattern = match ($market) {
                            'moneyline' => '/^(Home|Away)$/i',
                            'spread' => '/^(Home|Away) ([+-]?\d+(?:\.\d+)?)$/i',
                            default => '/^(Over|Under) (\d+(?:\.\d+)?)$/i',
                        };
                        if (! preg_match($pattern, $label, $parts)) {
                            continue;
                        }

                        $side = strtolower($parts[1]);
                        $line = isset($parts[2]) ? (float) $parts[2] : null;
                        $id = hash('sha256', $market.'|'.$side.'|'.($line ?? ''));
                        $pairLine = $market === 'spread' && $side === 'away' ? -$line : $line;
                        $pairs[$market.'|'.($pairLine ?? '')][$side] = ['id' => $id, 'odds' => $quote['odds']];
                        if (! isset($markets[$id]) || $markets[$id]['odds'] < $quote['odds']) {
                            $markets[$id] = ['id' => $id, 'market' => $market, 'selection' => $side, 'line' => $line, ...$quote];
                        }
                    }

                    foreach ($pairs as $pair) {
                        if (count($pair) !== 2) {
                            continue;
                        }

                        $total = array_sum(array_map(fn (array $item): float => 1 / $item['odds'], $pair));
                        $bookId = (string) ($book['id'] ?? $book['name'] ?? '');
                        foreach ($pair as $item) {
                            $probabilities[$item['id']][$bookId] = (1 / $item['odds']) / $total;
                        }
                    }
                }
            }
        }

        $consensus = fn (array $quote): array => $this->ranking->withConsensus($quote, array_values($probabilities[$quote['id']] ?? []));

        return [
            'markets' => array_values(array_map($consensus, $markets)),
            'player' => $this->ranking->playerShortlist(array_values(array_map($consensus, $player)), 6),
            'ranking_version' => 2,
        ];
    }

    private function playerMarketName(string $name): ?string
    {
        $normalized = strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
        $canonical = [
            'Touchdowns por jugadores', 'Yardas terrestres', 'Yardas terrestres + yardas de recepción',
            'Acarreos', 'Recepciones', 'Yardas de recepción',
        ];
        if (in_array($name, $canonical, true)) {
            return $name;
        }

        $excluded = [
            'player points and assists', 'player longest reception', 'player longest pass completion',
            'player interceptions milestones', 'player triples', 'player assists',
        ];
        if (in_array($normalized, $excluded, true) || ! str_starts_with($normalized, 'player ')) {
            return null;
        }

        $labels = [
            'player touchdowns' => 'Touchdowns por jugadores',
            'player total touchdowns' => 'Touchdowns por jugadores',
            'player to score a touchdown' => 'Touchdowns por jugadores',
            'player anytime touchdown scorer' => 'Touchdowns por jugadores',
            'player rushing yards' => 'Yardas terrestres',
            'player rush yards' => 'Yardas terrestres',
            'player rushing + receiving yards' => 'Yardas terrestres + yardas de recepción',
            'player rushing and receiving yards' => 'Yardas terrestres + yardas de recepción',
            'player rush + receiving yards' => 'Yardas terrestres + yardas de recepción',
            'player carries' => 'Acarreos',
            'player rushing attempts' => 'Acarreos',
            'player rush attempts' => 'Acarreos',
            'player receptions' => 'Recepciones',
            'player receiving yards' => 'Yardas de recepción',
        ];

        return $labels[$normalized] ?? $name;
    }
}
