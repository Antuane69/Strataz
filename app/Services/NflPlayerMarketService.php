<?php

namespace App\Services;

use App\Models\NflGame;

class NflPlayerMarketService
{
    public const TOUCHDOWNS = 'Touchdowns por jugadores';

    private const MARKETS = [
        'Touchdowns por jugadores' => ['player touchdowns', 'player total touchdowns', 'player to score a touchdown', 'player anytime touchdown scorer', 'anytime touchdown scorer', 'anytime touchdown', 'touchdown scorer', 'player touchdown scorer'],
        'Yardas terrestres' => ['player rushing yards', 'player rush yards', 'rushing yards', 'player total rushing yards'],
        'Yardas terrestres + yardas de recepción' => ['player rushing + receiving yards', 'player rushing and receiving yards', 'player rush + receiving yards', 'player rushing & receiving yards', 'player rushing receiving yards', 'rushing + receiving yards', 'rushing and receiving yards', 'player rushing + receiving total yards'],
        'Acarreos' => ['player carries', 'player rushing attempts', 'player rush attempts', 'rushing attempts'],
        'Recepciones' => ['player receptions', 'player total receptions', 'receptions', 'player receiving receptions'],
        'Yardas de recepción' => ['player receiving yards', 'player total receiving yards', 'receiving yards', 'player reception yards'],
        'Player Passing Completions' => ['player passing completions'],
        'Player Passing Touchdowns' => ['player passing touchdowns'],
        'Player Interceptions' => ['player interceptions'],
        'Player Kicking Points' => ['player kicking points'],
        'Player Passing Yards' => ['player passing yards'],
    ];

    public function market(string $name): ?string
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
        $normalized = preg_replace('/^(?:home|away)\s+/', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+(?:over\s*\/\s*under|o\/u)$/', '', $normalized) ?? $normalized;
        foreach (self::MARKETS as $market => $aliases) {
            if ($normalized === mb_strtolower($market) || in_array($normalized, $aliases, true)) {
                return $market;
            }
        }

        return null;
    }

    public function quote(array $bet, string $label): ?array
    {
        $name = (string) ($bet['name'] ?? '');
        $market = $this->market($name);
        $threshold = match (mb_strtolower($name)) {
            'anytime goal scorer', 'home anytime goal scorer', 'away anytime goal scorer',
            'anytime touchdown scorer', 'player anytime touchdown scorer', 'player to score a touchdown', 'touchdown scorer' => 1,
            'multi try scorer (2 or more)', 'multi touchdown scorer (2 or more)', 'home multi touchdown scorer (2 or more)', 'away multi touchdown scorer (2 or more)', '2+ touchdowns', 'player 2+ touchdowns' => 2,
            'multi touchdown scorer (3 or more)', 'home multi touchdown scorer (3 or more)', 'away multi touchdown scorer (3 or more)' => 3,
            default => null,
        };
        if ($threshold !== null) {
            $market = self::TOUCHDOWNS;
        }

        if ($market === null) {
            return null;
        }
        if (preg_match('/^(.+?)\s*[-–]\s*(Over|Under)\s+(-?\d+(?:\.\d+)?)$/iu', $label, $parts)) {
            $player = trim($parts[1]);
            $selection = strtolower($parts[2]);
            $line = (float) $parts[3];
        } elseif ($market === self::TOUCHDOWNS && preg_match('/^(.+?)\s*[-–]\s*(\d+)\+$/u', $label, $parts)) {
            $player = trim($parts[1]);
            $selection = 'at_least';
            $line = (float) $parts[2];
        } elseif ($threshold !== null && preg_match('/^(.+?)\s*[-–]\s*(Yes|No)$/iu', $label, $parts)) {
            $player = trim($parts[1]);
            $selection = strtolower($parts[2]) === 'yes' ? 'at_least' : 'under';
            $line = $selection === 'at_least' ? (float) $threshold : $threshold - 0.5;
        } elseif ($market === self::TOUCHDOWNS && $threshold !== null && preg_match('/^[\p{L}][\p{L}\s.\x{2019}\x{0027}-]+$/u', $label)
            && ! in_array(mb_strtolower($label), ['yes', 'no', 'none', 'no touchdown', 'no scorer', 'no goalscorer', 'no goal scorer', 'other', 'any other player', 'any other scorer'], true)) {
            $player = trim($label);
            $selection = 'at_least';
            $line = (float) $threshold;
        } else {
            return null;
        }

        $id = hash('sha256', $market.'|'.mb_strtolower($player).'|'.$selection.'|'.$line);

        return ['id' => $id, 'market' => $market, 'selection' => $selection, 'line' => $line, 'player_name' => $player, 'provider_market' => $name];
    }

    public function supports(array $leg): bool
    {
        return isset(self::MARKETS[$leg['market'] ?? '']) && filled($leg['player_name'] ?? null)
            && in_array($leg['selection'] ?? null, ['over', 'under', 'at_least'], true) && is_numeric($leg['line'] ?? null);
    }

    public function hasStatisticsRecommendations(NflGame $game): bool
    {
        return $game->analyses()->with('picks')->get()->flatMap->picks
            ->contains(fn ($pick): bool => collect($pick->legs ?? [])->contains(fn (array $leg): bool => $this->requiresPlayerStatistics($leg)));
    }

    public function requiresPlayerStatistics(array $leg): bool
    {
        return $this->supports($leg) && $leg['market'] !== self::TOUCHDOWNS;
    }

    public function outcome(array $leg, array $detail): string
    {
        $value = $this->observedValue($leg, $detail);
        if ($value === null) {
            return 'unresolved';
        }
        $margin = $value - (float) $leg['line'];
        if ($leg['selection'] === 'at_least') {
            return $margin >= 0 ? 'won' : 'lost';
        }
        if ($leg['selection'] === 'under') {
            $margin = -$margin;
        }

        return $margin > 0 ? 'won' : ($margin < 0 ? 'lost' : 'push');
    }

    public function observedValue(array $leg, array $detail): ?float
    {
        if (! $this->supports($leg)) {
            return null;
        }
        if ($leg['market'] === self::TOUCHDOWNS) {
            $touchdowns = $this->touchdowns($leg, $detail);

            return $touchdowns === null ? null : (float) $touchdowns;
        }

        $name = $this->normalizeName($leg['player_name']);
        $players = collect($detail['player_stats'] ?? [])->filter(function (array $player) use ($leg, $name): bool {
            if (is_numeric($leg['player_id'] ?? null)) {
                return is_numeric($player['id'] ?? null) && (int) $player['id'] === (int) $leg['player_id'];
            }

            return is_string($player['name'] ?? null) && $this->normalizeName($player['name']) === $name;
        });
        if ($players->count() !== 1) {
            return null;
        }

        $player = $players->first();
        $stats = $player['stats'];
        $rushing = $this->playerStat($player, 'rushing', 'yards');
        $receiving = $this->playerStat($player, 'receiving', 'yards');
        $value = match ($leg['market']) {
            'Yardas terrestres' => $rushing,
            'Yardas de recepción' => $receiving,
            'Yardas terrestres + yardas de recepción' => is_numeric($rushing) && is_numeric($receiving) ? (float) $rushing + (float) $receiving : null,
            'Acarreos' => $this->playerStat($player, 'rushing', 'total rushes'),
            'Recepciones' => $this->playerStat($player, 'receiving', 'total receptions'),
            'Player Passing Completions' => isset($stats['passing']['comp att']) ? explode('/', $stats['passing']['comp att'])[0] : null,
            'Player Passing Touchdowns' => $stats['passing']['passing touch downs'] ?? null,
            'Player Passing Yards' => $stats['passing']['yards'] ?? null,
            'Player Interceptions' => $stats['passing']['interceptions'] ?? null,
            'Player Kicking Points' => $stats['kicking']['points'] ?? null,
            default => null,
        };

        return is_numeric($value) ? (float) $value : null;
    }

    private function playerStat(array $player, string $group, string $field): mixed
    {
        return array_key_exists($group, $player['stats']) ? $player['stats'][$group][$field] ?? null : null;
    }

    private function touchdowns(array $leg, array $detail): ?int
    {
        if (! isset($detail['scoring']['home'], $detail['scoring']['away'])) {
            return null;
        }

        $events = collect([...$detail['scoring']['home'], ...$detail['scoring']['away']])->where('type', 'TD');
        if ($events->isEmpty()) {
            return 0;
        }
        $name = $this->normalizeName($leg['player_name']);
        $count = 0;
        foreach ($events as $event) {
            if (is_numeric($leg['player_id'] ?? null) && is_numeric($event['player_id'] ?? null)) {
                $count += (int) $event['player_id'] === (int) $leg['player_id'] ? 1 : 0;

                continue;
            }
            if (blank($event['player'] ?? null)) {
                return null;
            }
            $count += $this->normalizeName($event['player']) === $name ? 1 : 0;
        }

        return $count;
    }

    public function statistics(array $rows): array
    {
        $players = [];
        foreach ($rows as $row) {
            $teamPlayers = [];
            foreach ($row['groups'] ?? [] as $group) {
                $groupName = strtolower($group['name']);
                foreach ($group['players'] ?? [] as $item) {
                    $id = data_get($item, 'player.id');
                    $name = data_get($item, 'player.name');
                    if (! $id || ! $name) {
                        continue;
                    }
                    $teamPlayers[$id] ??= ['id' => $id, 'name' => $name, 'stats' => []];
                    $stats = collect($item['statistics'] ?? [])->pluck('value', 'name')->all();
                    $teamPlayers[$id]['stats'][$groupName] = $stats;
                }
            }
            foreach ($teamPlayers as $player) {
                $players[] = $player;
            }
        }

        return array_values($players);
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name) ?? $name));
    }
}
