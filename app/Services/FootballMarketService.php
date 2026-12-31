<?php

namespace App\Services;

use App\Models\FootballFixture;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

class FootballMarketService
{
    private const TEAM_STATS = ['corners' => 'Corner Kicks', 'shots' => 'Total Shots', 'shots_on_target' => 'Shots on Goal'];

    private const COUNT_LIMIT = 105;

    /** Normalize only the full-match markets for which a settlement rule exists. */
    public function parse(string $name, string $value): ?array
    {
        $name = strtolower(trim($name));
        $value = trim($value);
        $selection = strtolower($value);
        $side = str_starts_with($name, 'home ') ? 'home' : (str_starts_with($name, 'away ') ? 'away' : null);

        $market = match ($name) {
            'match winner' => 'result_1x2',
            'both teams score' => 'both_score',
            'goals over/under' => 'goals_total',
            'corners 1x2' => 'corners_1x2',
            'corners over under', 'corners over/under', 'total corners' => 'corners_total',
            'home corners over/under', 'away corners over/under', 'home team corners', 'away team corners' => 'team_corners',
            'shots.1x2', 'shots 1x2' => 'shots_1x2',
            'shotontarget 1x2', 'shots on target 1x2' => 'shots_on_target_1x2',
            'total shots', 'shots over/under' => 'shots_total',
            'total shotongoal', 'total shots on target', 'shots on target over/under' => 'shots_on_target_total',
            'home team shots', 'away team shots', 'home shots over/under', 'away shots over/under',
            'home shots total', 'away shots total', 'home team total shots', 'away team total shots' => 'team_shots',
            'home team shots on target', 'away team shots on target', 'home shots on target over/under', 'away shots on target over/under',
            'home shots on target total', 'away shots on target total', 'home team total shots on target', 'away team total shots on target' => 'team_shots_on_target',
            'anytime goal scorer', 'home anytime goal scorer', 'away anytime goal scorer', 'anytime goalscorer' => 'player_goals',
            'player shots', 'home player shots', 'away player shots', 'home player shots total', 'away player shots total' => 'player_shots',
            'player shots on target', 'home player shots on target', 'away player shots on target',
            'home player shots on target total', 'away player shots on target total', 'player shots on target total' => 'player_shots_on_target',
            'player goals', 'home player goals', 'away player goals', 'player goals over/under' => 'player_goals',
            default => null,
        };

        if ($market === null) {
            return null;
        }

        if (str_ends_with($market, '_1x2') || $market === 'both_score') {
            $allowed = $market === 'both_score' ? ['yes', 'no'] : ['home', 'draw', 'away'];

            return in_array($selection, $allowed, true) ? ['market' => $market, 'selection' => $selection, 'line' => null] : null;
        }

        if (str_starts_with($market, 'player_')) {
            // Some provider markets with a player-related name contain team totals.
            if ($side !== null && str_ends_with($name, ' total') && preg_match('/^(over|under) /i', $value)) {
                $market = $market === 'player_shots' ? 'team_shots' : 'team_shots_on_target';
            } else {
                return $this->parsePlayer($market, $name, $value, $side);
            }
        }

        if (! preg_match('/^(over|under) (\d+(?:\.0|\.5)?)$/D', $selection, $parts)) {
            return null;
        }
        $line = (float) $parts[2];
        if ($line > 100 || ($market === 'goals_total' && ! in_array($line, [1.5, 2.5, 3.5], true))) {
            return null;
        }

        return [
            'market' => $market, 'selection' => $parts[1], 'line' => $line,
            ...(str_starts_with($market, 'team_') ? ['team_side' => $side] : []),
        ];
    }

    private function parsePlayer(string $market, string $name, string $value, ?string $side): ?array
    {
        $line = null;
        $selection = 'at_least';
        $player = $value;
        if (str_contains($name, 'anytime goal')) {
            $line = 1.0;
        } elseif (preg_match('/^(.+?)\s+-\s+(\d+)\+?$/uD', $value, $parts) || preg_match('/^(.+?)\s+(\d+)\+$/uD', $value, $parts)) {
            $player = $parts[1];
            $line = (float) $parts[2];
        } elseif (preg_match('/^(.+?)\s+(?:-\s+)?(over|under)\s+(\d+(?:\.0|\.5)?)$/iuD', $value, $parts)) {
            $player = $parts[1];
            $selection = strtolower($parts[2]);
            $line = (float) $parts[3];
        }
        $player = trim($player);
        if ($line === null || $line > 30 || ($selection === 'at_least' && $line < 1)
            || mb_strlen($player) > 150 || ! preg_match('/\p{L}/u', $player)
            || preg_match('/^(no goal\s*scorer|no goals?|none|other|any other player|home|away|draw)$/iuD', $player)) {
            return null;
        }

        return ['market' => $market, 'selection' => $selection, 'line' => $line, 'player_name' => $player, 'team_side' => $side];
    }

    public function scope(array $leg): string
    {
        if (isset($leg['player_name'])) {
            return $leg['market'].'|player:'.$this->normalizeName($leg['player_name']);
        }

        return $leg['market'].(isset($leg['team_side']) ? '|'.$leg['team_side'] : '');
    }

    public function fingerprint(array $leg): string
    {
        $key = $leg['market'].'|'.$leg['selection'].'|'.$leg['line'];
        if (isset($leg['player_name'])) {
            $key .= '|'.$this->normalizeName($leg['player_name']);
        } elseif (isset($leg['team_side'])) {
            $key .= '|'.$leg['team_side'];
        }

        return hash('sha256', $key);
    }

    public function bindPlayer(array $leg, array $lineups, int $home, int $away): array
    {
        if (! isset($leg['player_name'])) {
            return $leg;
        }
        $players = [];
        foreach ($lineups as $lineup) {
            $team = (int) data_get($lineup, 'team.id');
            if (! in_array($team, [$home, $away], true)) {
                continue;
            }
            $side = $team === $home ? 'home' : 'away';
            foreach ([...($lineup['startXI'] ?? []), ...($lineup['substitutes'] ?? [])] as $row) {
                $players[] = ['id' => data_get($row, 'player.id'), 'name' => data_get($row, 'player.name'), 'side' => $side];
            }
        }
        $player = $this->findPlayer($leg, $players);
        if ($player !== null) {
            $leg['player_id'] = (int) $player['id'];
            $leg['team_side'] = $player['side'];
        }

        return $leg;
    }

    public function family(string $market): ?string
    {
        return match ($market) {
            'result_1x2', 'both_score', 'goals_total', 'player_goals' => 'goals',
            'corners_1x2', 'corners_total', 'team_corners' => 'corners',
            'shots_1x2', 'shots_total', 'team_shots', 'player_shots' => 'shots',
            'shots_on_target_1x2', 'shots_on_target_total', 'team_shots_on_target', 'player_shots_on_target' => 'shots_on_target',
            default => null,
        };
    }

    public function countOutcome(array $leg, int $count): string
    {
        $line = $leg['line'] ?? null;
        if (! is_numeric($line)) {
            return 'unresolved';
        }

        return match ($leg['selection'] ?? null) {
            'at_least' => $count >= $line ? 'won' : 'lost',
            'over', 'under' => $count == $line ? 'push' : (($leg['selection'] === 'over' ? $count > $line : $count < $line) ? 'won' : 'lost'),
            default => 'unresolved',
        };
    }

    public function teamOutcome(array $leg, int $home, int $away): string
    {
        $selection = $leg['selection'] ?? null;
        $market = $leg['market'] ?? '';
        if (str_ends_with($market, '_1x2')) {
            return in_array($selection, ['home', 'draw', 'away'], true)
                ? ($selection === ($home > $away ? 'home' : ($home < $away ? 'away' : 'draw')) ? 'won' : 'lost') : 'unresolved';
        }
        if ($market === 'both_score') {
            return in_array($selection, ['yes', 'no'], true)
                ? (($selection === 'yes') === ($home > 0 && $away > 0) ? 'won' : 'lost') : 'unresolved';
        }
        if (str_starts_with($market, 'team_')) {
            $count = match ($leg['team_side'] ?? null) {
                'home' => $home, 'away' => $away, default => null,
            };

            return $count === null ? 'unresolved' : $this->countOutcome($leg, $count);
        }

        return $this->countOutcome($leg, $home + $away);
    }

    public function teamCounts(array $row, string $family): ?array
    {
        $label = self::TEAM_STATS[$family] ?? null;
        if ($label === null) {
            return null;
        }
        $home = $this->teamCount($row, 'home', $label);
        $away = $this->teamCount($row, 'away', $label);

        return $home === null || $away === null ? null : [$home, $away];
    }

    public function outcome(array $leg, int $home, int $away, array $row = []): string
    {
        $market = $leg['market'] ?? '';
        $family = $this->family($market);
        if ($family === null) {
            return 'unresolved';
        }
        if (str_starts_with($market, 'player_')) {
            return $this->playerOutcome($leg, $row);
        }
        if ($family === 'goals') {
            return $this->teamOutcome($leg, $home, $away);
        }
        if (str_starts_with($market, 'team_')) {
            $count = $this->observedTeamCount($leg, $row);

            return $count === null ? 'unresolved' : $this->countOutcome($leg, $count);
        }
        $counts = $this->teamCounts($row, $family);

        return $counts === null ? 'unresolved' : $this->teamOutcome($leg, ...$counts);
    }

    /** Check whether the selected legs can all win, without estimating their joint probability. */
    public function compatible(array $legs): bool
    {
        if (count($legs) < 2 || count($legs) > 3 || collect($legs)->map(fn (array $leg): string => $this->scope($leg))->unique()->count() !== count($legs)) {
            return false;
        }

        return $this->compatibleCombination($legs);
    }

    public function compatibleCombination(array $legs): bool
    {
        if (count($legs) < 2 || count($legs) > 8) {
            return false;
        }
        $families = collect($legs)->groupBy(fn (array $leg): string => $this->family($leg['market'] ?? '') ?? 'unknown');
        if ($families->has('unknown')) {
            return false;
        }
        foreach ($families as $family => $group) {
            if (! $this->feasible($group->all(), $family)) {
                return false;
            }
        }
        foreach ($families->get('shots_on_target', collect()) as $target) {
            foreach ($families->get('shots', collect()) as $shots) {
                if ($this->covers($shots, $target) && $this->minimum($target) > $this->maximum($shots)) {
                    return false;
                }
            }
        }
        if ($families->has('shots') && $families->has('shots_on_target')
            && ! $this->compatibleShotCounts($families['shots']->all(), $families['shots_on_target']->all())) {
            return false;
        }
        foreach ($families->get('goals', collect())->where('market', 'player_goals') as $scorer) {
            foreach ($families->get('shots', collect())->concat($families->get('shots_on_target', collect())) as $shot) {
                if (isset($shot['player_name']) && $this->covers($shot, $scorer) && $this->minimum($scorer) > $this->maximum($shot)) {
                    return false;
                }
            }
        }

        return true;
    }

    private function feasible(array $legs, string $family): bool
    {
        return $this->feasiblePairs($legs, $family)->valid();
    }

    /** @return \Generator<int, array{int, int}> */
    private function feasiblePairs(array $legs, string $family): \Generator
    {
        $minimum = ['home' => 0, 'away' => 0, 'unknown' => 0];
        $teamLegs = [];
        $playerLegs = [];
        foreach ($legs as $leg) {
            if (str_starts_with($leg['market'], 'player_')) {
                if (empty($leg['player_name']) || $this->minimum($leg) > $this->maximum($leg)) {
                    return;
                }
                $side = $leg['team_side'] ?? 'unknown';
                if (! array_key_exists($side, $minimum)) {
                    return;
                }
                $playerLegs[$this->scope($leg)][] = $leg;
            } else {
                $teamLegs[] = $leg;
            }
        }
        foreach ($playerLegs as $group) {
            $lower = max(array_map($this->minimum(...), $group));
            $upper = min(array_map($this->maximum(...), $group));
            $sides = array_values(array_unique(array_filter(array_column($group, 'team_side'))));
            if ($lower > $upper || count($sides) > 1) {
                return;
            }
            $minimum[$sides[0] ?? 'unknown'] += $lower;
        }
        $limit = $family === 'goals' ? 35 : self::COUNT_LIMIT;
        $teamLegs = collect($teamLegs);
        $minimumTotal = array_sum($minimum);
        for ($home = $minimum['home']; $home <= $limit; $home++) {
            for ($away = $minimum['away']; $away <= $limit; $away++) {
                if ($home + $away >= $minimumTotal
                    && $teamLegs->every(fn (array $leg): bool => $this->teamOutcome($leg, $home, $away) === 'won')) {
                    yield [$home, $away];
                }
            }
        }
    }

    private function compatibleShotCounts(array $shots, array $targets): bool
    {
        $maximumAway = array_fill(0, self::COUNT_LIMIT + 1, -1);
        foreach ($this->feasiblePairs($shots, 'shots') as [$home, $away]) {
            $maximumAway[$home] = max($maximumAway[$home], $away);
        }
        for ($home = self::COUNT_LIMIT - 1; $home >= 0; $home--) {
            $maximumAway[$home] = max($maximumAway[$home], $maximumAway[$home + 1]);
        }
        foreach ($this->feasiblePairs($targets, 'shots_on_target') as [$home, $away]) {
            if ($maximumAway[$home] >= $away) {
                return true;
            }
        }

        return false;
    }

    private function minimum(array $leg): int
    {
        if (! is_numeric($leg['line'] ?? null)) {
            return 0;
        }

        return match ($leg['selection'] ?? null) {
            'over' => (int) floor($leg['line']) + 1,
            'at_least' => (int) ceil($leg['line']),
            default => 0,
        };
    }

    private function maximum(array $leg): int
    {
        return ($leg['selection'] ?? null) === 'under' && is_numeric($leg['line'] ?? null)
            ? (int) ceil($leg['line']) - 1 : PHP_INT_MAX;
    }

    private function covers(array $shots, array $target): bool
    {
        if ($shots['market'] === 'shots_total') {
            return true;
        }
        if ($shots['market'] === 'team_shots') {
            return isset($shots['team_side'], $target['team_side']) && $shots['team_side'] === $target['team_side'];
        }

        return isset($shots['player_name'], $target['player_name'])
            && $this->normalizeName($shots['player_name']) === $this->normalizeName($target['player_name']);
    }

    private function teamCount(array $row, string $side, string $label): ?int
    {
        $id = data_get($row, 'teams.'.$side.'.id');
        if ($id === null) {
            return null;
        }
        $team = collect($row['statistics'] ?? [])->first(fn (array $item): bool => (int) data_get($item, 'team.id') === (int) $id);
        $value = data_get(collect($team['statistics'] ?? [])->firstWhere('type', $label), 'value');

        return $this->nonNegativeInteger($value);
    }

    public function playerOutcome(array $leg, array $row): string
    {
        $observation = $this->playerObservation($leg, $row);
        if ($observation['minutes'] === 0) {
            return 'void';
        }

        return $observation['value'] === null ? 'unresolved' : $this->countOutcome($leg, $observation['value']);
    }

    /** @return array{minutes: ?int, value: ?int} */
    public function playerObservation(array $leg, array $row): array
    {
        $players = $this->players($row);
        $player = $this->findPlayer($leg, $players);
        if ($player === null && ! isset($leg['player_id'])) {
            $bound = $this->bindPlayer($leg, $row['lineups'] ?? [], (int) data_get($row, 'teams.home.id'), (int) data_get($row, 'teams.away.id'));
            if (isset($bound['player_id'])) {
                $player = $this->findPlayer($bound, $players);
            }
        }
        if ($player === null) {
            return ['minutes' => null, 'value' => null];
        }
        $minutes = $this->nonNegativeInteger(data_get($player, 'statistics.games.minutes'));
        if ($minutes === null || $minutes === 0) {
            return ['minutes' => $minutes, 'value' => null];
        }
        $path = match ($leg['market']) {
            'player_goals' => 'goals.total',
            'player_shots' => 'shots.total',
            'player_shots_on_target' => 'shots.on',
            default => null,
        };
        $value = $path === null ? null : $this->nonNegativeInteger(data_get($player['statistics'], $path));

        return ['minutes' => $minutes, 'value' => $value];
    }

    public function observedTeamCount(array $leg, array $row): ?int
    {
        $family = $this->family($leg['market'] ?? '');
        $side = $leg['team_side'] ?? null;

        return isset(self::TEAM_STATS[$family]) && in_array($side, ['home', 'away'], true)
            ? $this->teamCount($row, $side, self::TEAM_STATS[$family]) : null;
    }

    /** @return array<int, array{id: int, name: string, side: string, statistics: array}> */
    private function players(array $row): array
    {
        $players = [];
        $home = data_get($row, 'teams.home.id');
        $away = data_get($row, 'teams.away.id');
        foreach ($row['players'] ?? [] as $team) {
            $teamId = data_get($team, 'team.id');
            $side = $teamId == $home ? 'home' : ($teamId == $away ? 'away' : null);
            if ($teamId === null || $side === null) {
                continue;
            }
            foreach ($team['players'] ?? [] as $item) {
                $id = data_get($item, 'player.id');
                $name = data_get($item, 'player.name');
                if (is_numeric($id) && is_string($name)) {
                    $players[] = ['id' => (int) $id, 'name' => $name, 'side' => $side, 'statistics' => data_get($item, 'statistics.0', [])];
                }
            }
        }

        return $players;
    }

    private function findPlayer(array $leg, array $players): ?array
    {
        $side = $leg['team_side'] ?? null;
        $candidates = collect($players)->filter(fn (array $player): bool => is_numeric($player['id'] ?? null)
            && is_string($player['name'] ?? null) && ($side === null || $player['side'] === $side))->unique('id');
        if (isset($leg['player_id'])) {
            return $candidates->first(fn (array $player): bool => (int) $player['id'] === (int) $leg['player_id']);
        }
        $name = $this->normalizeName($leg['player_name'] ?? '');
        if ($name === '') {
            return null;
        }
        $exact = $candidates->filter(fn (array $player): bool => $this->normalizeName($player['name']) === $name);
        if ($exact->isNotEmpty()) {
            return $exact->count() === 1 ? $exact->first() : null;
        }
        $matches = $candidates->filter(fn (array $player): bool => $this->matchesInitials($name, $this->normalizeName($player['name'])));

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function normalizeName(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower(Str::ascii($name))));
    }

    private function matchesInitials(string $left, string $right): bool
    {
        $a = explode(' ', $left);
        $b = explode(' ', $right);
        if (count($a) < 2 || count($a) !== count($b) || end($a) !== end($b)) {
            return false;
        }
        foreach ($a as $index => $token) {
            if ($token !== $b[$index] && ! (min(strlen($token), strlen($b[$index])) === 1 && $token[0] === $b[$index][0])) {
                return false;
            }
        }

        return true;
    }

    private function nonNegativeInteger(mixed $value): ?int
    {
        return is_numeric($value) && $value >= 0 && (float) $value === (float) (int) $value ? (int) $value : null;
    }

    /** Supply only archived statistics that were available at the prediction cutoff. */
    public function historicalEvidence(FootballFixture $fixture, CarbonImmutable $cutoff): array
    {
        $history = [];
        foreach (['home', 'away'] as $side) {
            $teamId = $fixture->{$side.'_team_id'};
            $history[$side] = FootballFixture::where('league_id', $fixture->league_id)->where('status', 'FT')
                ->where('kickoff_at', '<', $cutoff)->where('finalized_at', '<', $cutoff)->whereNotNull('final_snapshot')
                ->where(fn ($query) => $query->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId))
                ->orderByDesc('kickoff_at')->limit(5)->get()->map(function (FootballFixture $match) use ($teamId): array {
                    $row = data_get($match->final_snapshot, 'fixture', []);
                    $position = $match->home_team_id === $teamId ? 'home' : 'away';
                    $opponent = $position === 'home' ? 'away' : 'home';
                    $metrics = [];
                    foreach (self::TEAM_STATS as $key => $label) {
                        $metrics[$key] = ['for' => $this->teamCount($row, $position, $label), 'against' => $this->teamCount($row, $opponent, $label)];
                    }
                    $players = collect($this->players($row))->where('side', $position)->filter(fn (array $player): bool => data_get($player, 'statistics.games.minutes', 0) > 0)
                        ->map(fn (array $player): array => [
                            'id' => $player['id'], 'name' => $player['name'], 'minutes' => data_get($player, 'statistics.games.minutes'),
                            'shots' => data_get($player, 'statistics.shots.total'), 'shots_on_target' => data_get($player, 'statistics.shots.on'),
                            'goals' => data_get($player, 'statistics.goals.total'),
                        ])->values()->all();

                    return ['kickoff_at' => $match->kickoff_at->toIso8601String(), 'opponent' => data_get($row, 'teams.'.$opponent.'.name'),
                        'position' => $position, 'statistics' => $metrics, 'players' => $players];
                })->all();
        }

        return $history;
    }
}
