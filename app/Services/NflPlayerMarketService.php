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

    public function hasRecommendations(NflGame $game): bool
    {
        return $game->analyses()->with('picks')->get()->flatMap->picks
            ->contains(fn ($pick): bool => collect($pick->legs ?? [])->contains(fn (array $leg): bool => $this->supports($leg)));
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

        $name = mb_strtolower(trim($leg['player_name']));
        $players = collect($detail['player_stats'] ?? [])->filter(fn (array $player): bool => mb_strtolower(trim($player['name'])) === $name);
        if ($players->count() !== 1) {
            return null;
        }

        $stats = $players->first()['stats'];
        $rushing = $stats['rushing']['yards'] ?? null;
        $receiving = $stats['receiving']['yards'] ?? null;
        $value = match ($leg['market']) {
            self::TOUCHDOWNS => $this->touchdowns($detail, $name),
            'Yardas terrestres' => $rushing ?? (isset($stats['rushing']) ? null : 0),
            'Yardas de recepción' => $receiving ?? (isset($stats['receiving']) ? null : 0),
            'Yardas terrestres + yardas de recepción' => (isset($stats['rushing']) && ! is_numeric($rushing)) || (isset($stats['receiving']) && ! is_numeric($receiving)) ? null : (float) ($rushing ?? 0) + (float) ($receiving ?? 0),
            'Acarreos' => $stats['rushing']['total rushes'] ?? (isset($stats['rushing']) ? null : 0),
            'Recepciones' => $stats['receiving']['total receptions'] ?? (isset($stats['receiving']) ? null : 0),
            'Player Passing Completions' => isset($stats['passing']['comp att']) ? explode('/', $stats['passing']['comp att'])[0] : null,
            'Player Passing Touchdowns' => $stats['passing']['passing touch downs'] ?? null,
            'Player Passing Yards' => $stats['passing']['yards'] ?? null,
            'Player Interceptions' => $stats['passing']['interceptions'] ?? null,
            'Player Kicking Points' => $stats['kicking']['points'] ?? null,
            default => null,
        };

        return is_numeric($value) ? (float) $value : null;
    }

    private function touchdowns(array $detail, string $name): ?int
    {
        if (! isset($detail['scoring']['home'], $detail['scoring']['away'])) {
            return null;
        }

        $events = collect([...$detail['scoring']['home'], ...$detail['scoring']['away']])->where('type', 'TD');
        if ($events->contains(fn (array $event): bool => blank($event['player'] ?? null))) {
            return null;
        }

        return $events->filter(fn (array $event): bool => mb_strtolower(trim($event['player'])) === $name)->count();
    }

    public function statistics(array $rows): array
    {
        $players = [];
        foreach ($rows as $row) {
            foreach ($row['groups'] ?? [] as $group) {
                foreach ($group['players'] ?? [] as $item) {
                    $id = data_get($item, 'player.id');
                    $name = data_get($item, 'player.name');
                    if (! $id || ! $name) {
                        continue;
                    }
                    $players[$id] ??= ['id' => $id, 'name' => $name, 'stats' => []];
                    $players[$id]['stats'][strtolower($group['name'])] = collect($item['statistics'] ?? [])->pluck('value', 'name')->all();
                }
            }
        }

        return array_values($players);
    }
}
