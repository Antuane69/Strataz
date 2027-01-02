<?php

namespace App\Services;

use App\Jobs\RecoverCustomParlayMarketData;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\PersonalBet;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CustomParlayMarketDataService
{
    private const RESULTS = ['won', 'lost', 'push', 'void'];

    public function __construct(private NflPlayerMarketService $nfl, private FootballMarketService $football, private ProviderClient $providers) {}

    public function pendingMatches(string $league): Builder
    {
        return DB::table('personal_bet_parlay_matches as matches')
            ->join('personal_bets as bets', 'bets.id', '=', 'matches.personal_bet_id')
            ->where('matches.league', $league)
            ->where(function (Builder $query): void {
                $query->where('bets.status', 'pending')->orWhere(function (Builder $automatic): void {
                    $automatic->where('bets.automatic_result', 'lost')
                        ->where(fn (Builder $results) => $results->whereNull('bets.custom_parlay_results')->orWhere('bets.custom_parlay_results->complete', false));
                });
            });
    }

    public function selections(NflGame|FootballFixture $match, bool $correction = false): array
    {
        $league = OddsHistoryService::league($match);
        $matches = $correction ? DB::table('personal_bet_parlay_matches as matches')->where('matches.league', $league) : $this->pendingMatches($league);
        $bets = PersonalBet::whereIn('id', $matches->where('matches.match_id', $match->id)->select('matches.personal_bet_id'))
            ->when($correction, fn ($query) => $query->where(fn ($eligible) => $eligible->where('status', 'pending')->orWhereNotNull('automatic_settled_at')))
            ->get(['id', 'custom_parlay_snapshot']);

        return $bets->flatMap(fn (PersonalBet $bet): array => $bet->custom_parlay_snapshot['legs'] ?? [])
            ->filter(fn (array $leg): bool => ($leg['league'] ?? null) === $league
                && (int) ($leg['match_id'] ?? 0) === $match->id
                && MatchSchedule::reviewReason($match, data_get($leg, 'match.kickoff_at')) === null
                && $this->requiresStatistics($match, $leg))
            ->unique(fn (array $leg): string => $this->key($leg))->values()->all();
    }

    private function requiresStatistics(NflGame|FootballFixture $match, array $leg): bool
    {
        if ($match instanceof NflGame) {
            return $this->nfl->supports($leg);
        }

        return str_starts_with($leg['market'] ?? '', 'player_')
            || in_array($this->football->family($leg['market'] ?? ''), ['corners', 'shots', 'shots_on_target'], true);
    }

    public function key(array $leg): string
    {
        return hash('sha256', json_encode([
            $leg['market'] ?? null, $leg['selection'] ?? null,
            isset($leg['line']) ? (float) $leg['line'] : null,
            $leg['player_id'] ?? null, mb_strtolower(trim($leg['player_name'] ?? '')), $leg['team_side'] ?? null,
        ], JSON_THROW_ON_ERROR));
    }

    public function confirmedEvidence(NflGame|FootballFixture $match, array $leg): ?array
    {
        $evidence = data_get($match->detail, 'custom_market_evidence.observations.'.$this->key($leg));

        return is_array($evidence) && in_array($evidence['result'] ?? null, self::RESULTS, true) ? $evidence : null;
    }

    private function observation(NflGame|FootballFixture $match, array $leg, array $data): array
    {
        if ($match instanceof NflGame) {
            return ['result' => $this->nfl->outcome($leg, $data), 'observed' => $this->nfl->observedValue($leg, $data)];
        }

        $home = data_get($match->final_snapshot, 'fixture.score.fulltime.home') ?? data_get($match->scores, 'home.total');
        $away = data_get($match->final_snapshot, 'fixture.score.fulltime.away') ?? data_get($match->scores, 'away.total');
        if (! is_numeric($home) || ! is_numeric($away)) {
            return ['result' => 'unresolved', 'observed' => null];
        }

        $market = $leg['market'];
        $observed = str_starts_with($market, 'player_') ? $this->football->playerObservation($leg, $data)
            : (str_starts_with($market, 'team_') ? $this->football->observedTeamCount($leg, $data) : $this->football->teamCounts($data, $this->football->family($market)));

        return ['result' => $this->football->outcome($leg, (int) $home, (int) $away, $data), 'observed' => $observed];
    }

    public function missing(NflGame|FootballFixture $match, array $legs, array $data): array
    {
        return array_values(array_filter($legs, fn (array $leg): bool => $this->observation($match, $leg, $data)['result'] === 'unresolved'));
    }

    public function deferMissing(NflGame|FootballFixture $match, array $legs, array $data, array $detail): array
    {
        if ($this->missing($match, $legs, $data) !== []) {
            $detail['custom_market_evidence'] ??= ['attempts' => 0, 'next_retry_at' => now()->addMinutes(30)->toIso8601String(), 'observations' => []];
        }

        return $detail;
    }

    private function dueSelections(NflGame|FootballFixture $match): array
    {
        if ($match->finalized_at === null || $match->final_snapshot === null || ! in_array($match->status, ['FT', 'AOT'], true)) {
            return [];
        }
        $state = data_get($match->detail, 'custom_market_evidence', []);
        if (($state['attempts'] ?? 0) >= 6 || (isset($state['next_retry_at']) && CarbonImmutable::parse($state['next_retry_at'])->isFuture())) {
            return [];
        }

        $data = $match instanceof NflGame ? data_get($match->final_snapshot, 'detail', []) : data_get($match->final_snapshot, 'fixture', []);

        return array_values(array_filter($this->missing($match, $this->selections($match), $data), fn (array $leg): bool => $this->confirmedEvidence($match, $leg) === null));
    }

    public function schedule(string $league): void
    {
        if (! $this->providers->sportsQuotaAvailable($league === 'nfl' ? 'sports' : 'football', 'closing')) {
            return;
        }
        $model = $league === 'nfl' ? NflGame::query() : FootballFixture::where('league_id', config('pixelstats.football.league'));
        $model->whereNotNull('finalized_at')->whereIn('id', $this->pendingMatches($league)->select('matches.match_id'))
            ->chunkById(50, function ($matches) use ($league): void {
                foreach ($matches as $match) {
                    if ($this->dueSelections($match) !== []) {
                        RecoverCustomParlayMarketData::dispatch($league, $match->id);
                    }
                }
            });
    }

    public function retryMatch(string $league, int $matchId): bool
    {
        $match = $league === 'nfl' ? NflGame::find($matchId)
            : FootballFixture::where('league_id', config('pixelstats.football.league'))->find($matchId);
        if ($match === null || $this->dueSelections($match) === [] || ! $this->providers->sportsQuotaAvailable($league === 'nfl' ? 'sports' : 'football', 'closing')) {
            return false;
        }

        RecoverCustomParlayMarketData::dispatch($league, $matchId);

        return true;
    }

    public function recover(NflGame|FootballFixture $match): void
    {
        $legs = $this->dueSelections($match);
        $provider = $match instanceof NflGame ? 'sports' : 'football';
        if ($legs === [] || ! $this->providers->sportsQuotaAvailable($provider, 'closing')) {
            return;
        }

        $observations = [];
        $attempted = false;
        if ($match instanceof NflGame) {
            $data = $match->final_snapshot['detail'] ?? [];
            $playerLegs = array_values(array_filter($legs, fn (array $leg): bool => $this->nfl->requiresPlayerStatistics($leg)));
            $touchdownLegs = array_values(array_filter($legs, fn (array $leg): bool => ($leg['market'] ?? null) === NflPlayerMarketService::TOUCHDOWNS));
            if ($playerLegs !== []) {
                $players = $this->providers->sports('games/statistics/players', ['id' => $match->external_id], 0, true, 'closing');
                $attempted = ! ProviderClient::sportsQuotaError($players['error']);
                if ($players['error'] === null && $this->hasTeams($match, $players['data'], 'groups')) {
                    $data['player_stats'] = $this->nfl->statistics($players['data']);
                    $observations += $this->resolvedObservations($match, $playerLegs, $data, $players['fetched_at']);
                }
            }
            if ($touchdownLegs !== []) {
                $events = $this->providers->sports('games/events', ['id' => $match->external_id], 0, true, 'closing');
                $attempted = $attempted || ! ProviderClient::sportsQuotaError($events['error']);
                if ($events['error'] === null && ($scoring = app(NflDataService::class)->confirmedScoring($match, $events['data'])) !== null) {
                    $data['scoring'] = $scoring;
                    $observations += $this->resolvedObservations($match, $touchdownLegs, $data, $events['fetched_at']);
                }
            }
        } else {
            $row = $match->final_snapshot['fixture'] ?? [];
            foreach (['players', 'statistics'] as $section) {
                $required = array_values(array_filter($legs, fn (array $leg): bool => str_starts_with($leg['market'], 'player_') === ($section === 'players')));
                if ($required === []) {
                    continue;
                }
                $result = $this->providers->football('fixtures/'.$section, ['fixture' => $match->external_id], 0, true, 'closing');
                $attempted = $attempted || ! ProviderClient::sportsQuotaError($result['error']);
                if ($result['error'] === null && $this->hasTeams($match, $result['data'], $section)) {
                    $candidate = $row;
                    $candidate[$section] = $result['data'];
                    $observations += $this->resolvedObservations($match, $required, $candidate, $result['fetched_at']);
                }
            }
        }

        if (! $attempted) {
            return;
        }

        DB::transaction(function () use ($match, $observations): void {
            $current = $match->newQuery()->lockForUpdate()->findOrFail($match->id);
            if ($current->final_snapshot !== $match->final_snapshot) {
                return;
            }
            $detail = $current->detail ?? [];
            $state = $detail['custom_market_evidence'] ?? [];
            $attempts = ($state['attempts'] ?? 0) + 1;
            $minutes = [120, 360, 720, 1440, 1440, 1440][min($attempts - 1, 5)];
            $detail['custom_market_evidence'] = [
                'attempts' => $attempts, 'next_retry_at' => now()->addMinutes($minutes)->toIso8601String(),
                'observations' => ($state['observations'] ?? []) + $observations,
            ];
            $current->update(['detail' => $detail]);
        }, 3);

        app(PortfolioBetSettlementService::class)->settleGame($match->refresh());
    }

    private function resolvedObservations(NflGame|FootballFixture $match, array $legs, array $data, string $confirmedAt): array
    {
        $resolved = [];
        foreach ($legs as $leg) {
            $evidence = $this->observation($match, $leg, $data);
            if (in_array($evidence['result'], self::RESULTS, true)) {
                $resolved[$this->key($leg)] = [...$evidence, 'confirmed_at' => $confirmedAt];
            }
        }

        return $resolved;
    }

    private function hasTeams(NflGame|FootballFixture $match, array $rows, string $section): bool
    {
        $match->loadMissing('homeTeam', 'awayTeam');
        $teams = collect($rows)->filter(fn (array $row): bool => ! empty($row[$section]))->pluck('team.id')->map(fn ($id): int => (int) $id)->all();

        return in_array((int) $match->homeTeam->external_id, $teams, true) && in_array((int) $match->awayTeam->external_id, $teams, true);
    }
}
