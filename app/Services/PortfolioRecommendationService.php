<?php

namespace App\Services;

use App\Models\FootballPick;
use App\Models\GamePick;
use Illuminate\Support\Str;

class PortfolioRecommendationService
{
    private const MARKETS = [
        'moneyline' => 'Ganador (Moneyline)', 'spread' => 'Spread', 'total' => 'Total de puntos',
        'result_1x2' => 'Resultado final (1X2)', 'goals_total' => 'Total de goles', 'both_score' => 'Ambos equipos marcan',
        'corners_total' => 'Total de tiros de esquina', 'team_corners' => 'Tiros de esquina del equipo',
        'corners_1x2' => 'Ganador de tiros de esquina', 'shots_total' => 'Total de tiros',
        'team_shots' => 'Tiros del equipo', 'shots_1x2' => 'Equipo con más tiros',
        'shots_on_target_total' => 'Total de tiros a puerta', 'team_shots_on_target' => 'Tiros a puerta del equipo',
        'shots_on_target_1x2' => 'Equipo con más tiros a puerta', 'player_shots' => 'Tiros del jugador',
        'player_shots_on_target' => 'Tiros a puerta del jugador', 'player_goals' => 'Goles del jugador',
    ];

    public function resolve(string $league, int $pickId): array
    {
        if ($league === 'nfl') {
            $pick = GamePick::with('gameAnalysis.nflGame.homeTeam', 'gameAnalysis.nflGame.awayTeam')->findOrFail($pickId);
            $analysis = $pick->gameAnalysis;
            $game = $analysis->nflGame;
            $leagueName = 'NFL';
            $sport = 'american_football';
        } elseif ($league === 'football') {
            $pick = FootballPick::with('footballAnalysis.footballFixture.homeTeam', 'footballAnalysis.footballFixture.awayTeam')->findOrFail($pickId);
            $analysis = $pick->footballAnalysis;
            $game = $analysis->footballFixture;
            abort_unless($game->league_id === (int) config('pixelstats.football.league'), 404);
            $leagueName = 'Premier League';
            $sport = 'football';
        } else {
            abort(404);
        }

        abort_unless(in_array($pick->type, ['individual', 'parlay'], true), 404);
        $legs = $pick->type === 'parlay'
            ? ($pick->legs ?? [])
            : [[...$pick->only(['market', 'selection', 'line', 'odds', 'bookmaker']), ...($pick->legs[0] ?? [])]];
        abort_unless(count($legs) >= ($pick->type === 'parlay' ? 2 : 1), 404);

        $home = $game->homeTeam->name;
        $away = $game->awayTeam->name;
        $selections = collect($legs)->map(function (array $leg) use ($home, $away): array {
            abort_unless(is_string($leg['market'] ?? null) && is_string($leg['selection'] ?? null), 404);

            return [
                ...collect($leg)->only(['id', 'market', 'selection', 'line', 'team_side', 'player_name', 'player_id', 'odds', 'bookmaker', 'observed_at'])->all(),
                'label' => $this->label($leg, $home, $away),
            ];
        })->values()->all();

        $recommendedOdds = $pick->odds !== null && $pick->odds >= 1.01 && $pick->odds <= 999999.99
            ? number_format($pick->odds, 2, '.', '') : null;
        $match = $home.' vs '.$away;
        $description = $leagueName.' · '.$match.' · '.($pick->type === 'parlay' ? 'Parlay: ' : '').implode(' / ', array_column($selections, 'label'));

        return [
            'league' => $league, 'league_name' => $leagueName, 'sport' => $sport, 'type' => $pick->type,
            'pick_id' => $pick->id, 'analysis_id' => $analysis->id, 'game_id' => $game->id,
            'generated_at' => $analysis->generated_at->toIso8601String(), 'kickoff_at' => $game->kickoff_at->toIso8601String(),
            'mode' => data_get($analysis->content, 'mode') ?? ($analysis->generated_at->lt($game->kickoff_at) ? 'pregame' : 'retrospective'),
            'match' => $match, 'description' => Str::limit($description, 1000, ''),
            'recommended_odds' => $recommendedOdds, 'quoted_odds' => $pick->odds,
            'bookmaker' => $pick->bookmaker, 'selections' => $selections,
        ];
    }

    public function label(array $leg, string $home, string $away): string
    {
        return (self::MARKETS[$leg['market']] ?? $leg['market']).': '.$this->selection($leg, $home, $away);
    }

    private function selection(array $leg, string $home, string $away): string
    {
        $side = $leg['team_side'] ?? null;
        $prefix = $leg['player_name'] ?? match ($side) {
            'home' => $home, 'away' => $away, default => '',
        };
        $selection = $leg['selection'];
        $line = $leg['line'] ?? null;
        $label = match ($selection) {
            'home' => $home, 'away' => $away, 'draw' => 'Empate',
            'over' => 'Más de', 'under' => 'Menos de', 'yes' => 'Sí', 'no' => 'No',
            'at_least' => '', default => $selection,
        };
        if ($line !== null) {
            $formatted = (string) (float) $line;
            $label = $selection === 'at_least' ? $formatted.'+' : $label.' '.(in_array($selection, ['home', 'away'], true) && $line > 0 ? '+' : '').$formatted;
        }

        return ($prefix !== '' ? $prefix.' · ' : '').$label;
    }

    public static function matchUrl(array $recommendation): string
    {
        return route($recommendation['league'] === 'nfl' ? 'public.detalle' : 'football.show', $recommendation['game_id'], absolute: false);
    }
}
