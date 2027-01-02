<?php

namespace App\Services;

use App\Models\NflGame;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ParlayEvaluationService
{
    public const VERSION = 'local-parlay-v1';

    public const MAX_LEGS = 8;

    private const NFL_SCORE = ['moneyline', 'spread', 'total'];

    private const FOOTBALL_SCORE = ['result_1x2', 'goals_total', 'both_score'];

    public function __construct(private ParlayCatalogService $catalog, private FootballGoalModel $goals, private FootballMarketService $football, private PickSettlementService $nfl, private NflAdvancedModel $advanced) {}

    public function evaluate(array $refs, ?float $odds = null, bool $lock = false): array
    {
        $resolved = $this->catalog->resolve($refs, $lock);
        $legs = $resolved['legs'];
        $groups = collect($legs)->groupBy(fn (array $leg): string => $leg['league'].'|'.$leg['match_id']);
        $reports = [];
        $issues = [];
        $teamMatches = [];
        $independent = true;
        foreach ($groups as $key => $group) {
            $group = $group->values()->all();
            $catalog = $resolved['catalogs'][$key];
            $match = $catalog['match'];
            $league = $match['league'];
            foreach (['home', 'away'] as $side) {
                $team = $league.'|'.$match[$side]['id'];
                if (isset($teamMatches[$team])) {
                    $independent = false;
                }
                $teamMatches[$team] = true;
            }
            $compatibility = $this->compatibility($league, $group);
            foreach ($compatibility as $issue) {
                $issues[] = [...$issue, 'match_id' => $match['id'], 'league' => $league];
            }
            if (collect($group)->contains('stale', true)) {
                $issues[] = ['level' => 'warning', 'message' => 'Hay cuotas guardadas que superaron el intervalo de actualización del proveedor. Comprueba la cuota real.', 'match_id' => $match['id'], 'league' => $league];
            }
            $hasError = collect($compatibility)->contains('level', 'error');
            $report = $hasError ? ['method' => 'incompatible', 'distribution' => null, 'sample' => null] : $this->groupProbability($catalog, $group);
            if (! $hasError && $report['distribution'] === null) {
                $issues[] = ['level' => 'warning', 'message' => count($group) === 1 ? 'No hay una probabilidad estadística disponible para esta selección.' : 'La dependencia entre estas selecciones no tiene un modelo conjunto con muestra suficiente.', 'match_id' => $match['id'], 'league' => $league];
            } elseif (count($group) > 1 && $report['distribution'] !== null) {
                $issues[] = ['level' => 'info', 'message' => 'Las selecciones de este encuentro se evaluaron en los mismos escenarios, considerando su dependencia.', 'match_id' => $match['id'], 'league' => $league];
            }
            $reports[] = ['league' => $league, 'match_id' => $match['id'], 'match' => $match['home']['name'].' vs '.$match['away']['name'], 'leg_count' => count($group), ...$report];
        }
        if (count($reports) > 1) {
            $issues[] = $independent
                ? ['level' => 'info', 'message' => 'Entre encuentros distintos se utiliza la independencia como aproximación.']
                : ['level' => 'warning', 'message' => 'Un mismo equipo aparece en distintos encuentros. No se dispone de una estimación de la dependencia entre ellos.'];
        }
        $compatible = ! collect($issues)->contains('level', 'error');
        $conditional = collect($legs)->contains(fn (array $leg): bool => data_get($leg, 'estimate.conditional_on_playing') === true);
        if ($conditional) {
            $issues[] = ['level' => 'info', 'message' => 'Las probabilidades de jugadores están condicionadas a su participación en el partido.'];
        }
        $distribution = $compatible && $independent && $reports !== [] && collect($reports)->every(fn (array $group): bool => $group['distribution'] !== null)
            ? $this->combine(array_column($reports, 'distribution')) : null;
        $marginals = collect($legs)->pluck('estimate.win_probability')->filter(fn ($p): bool => $p !== null);
        $bounds = $compatible && $marginals->count() === count($legs) && $legs !== [] && $distribution === null
            ? ['min' => max(0, $marginals->sum() - count($legs) + 1), 'max' => $marginals->min()] : null;
        $valuation = $this->valuation($distribution, $odds);
        if ($distribution !== null && $distribution['partial'] > 0.000001 && $odds !== null) {
            $issues[] = ['level' => 'warning', 'message' => 'Hay escenarios con reembolsos parciales. El valor esperado exacto depende de la cuota reducida y las reglas de la casa.'];
        }

        return [
            'version' => self::VERSION, 'legs' => $legs, 'groups' => $reports, 'issues' => $issues, 'compatible' => $compatible,
            'distribution' => $distribution, 'bounds' => $bounds, 'conditional_on_playing' => $conditional,
            'method' => $distribution === null ? null : (count($reports) > 1 ? 'independent_matches' : $reports[0]['method']),
            ...$valuation, 'evaluated_at' => now()->toIso8601String(),
        ];
    }

    private function compatibility(string $league, array $legs): array
    {
        if (count($legs) < 2) {
            return [];
        }
        if (collect($legs)->pluck('selection_id')->unique()->count() !== count($legs)) {
            return [['level' => 'error', 'message' => 'La misma selección aparece más de una vez. Elimínala para continuar.']];
        }
        $issues = [];
        if ($league === 'football' && ! $this->football->compatibleCombination($legs)) {
            $issues[] = ['level' => 'error', 'message' => 'Las selecciones de fútbol no pueden cumplirse simultáneamente según las reglas de sus mercados.'];
        }
        $score = array_values(array_filter($legs, fn (array $leg): bool => in_array($leg['market'], $league === 'nfl' ? self::NFL_SCORE : self::FOOTBALL_SCORE, true)));
        $groups = ['score' => $score];
        if ($league === 'football') {
            foreach (['corners', 'shots', 'shots_on_target'] as $family) {
                $groups[$family] = array_values(array_filter($legs, fn (array $leg): bool => ! str_starts_with($leg['market'], 'player_') && $this->football->family($leg['market']) === $family));
            }
        }
        foreach ($groups as $family => $items) {
            if (count($items) < 2) {
                continue;
            }
            $result = $this->gridCompatibility($league, $family, $items);
            if (! $result['feasible'] && $league === 'nfl') {
                $issues[] = ['level' => 'error', 'message' => 'Las líneas de marcador de NFL no pueden cumplirse simultáneamente.'];
            } elseif ($result['redundant']) {
                $issues[] = ['level' => 'warning', 'message' => 'Una de las selecciones implica otra de la combinación. Considera eliminar la línea redundante.'];
            }
        }
        $playerGroups = collect($legs)->filter(fn (array $leg): bool => filled($leg['player_name'] ?? null))
            ->groupBy(fn (array $leg): string => $leg['market'].'|'.NflAdvancedModel::playerKey($leg['player_name']));
        foreach ($playerGroups as $items) {
            if ($items->count() < 2) {
                continue;
            }
            $ranges = $items->map(fn (array $leg): array => $this->winningInterval($leg))->values();
            if ($ranges->max('min') > $ranges->min('max')) {
                $issues[] = ['level' => 'error', 'message' => 'Las líneas del mismo jugador y estadística son incompatibles.'];
            } else {
                foreach ($ranges as $i => $a) {
                    foreach ($ranges as $j => $b) {
                        if ($i !== $j && $a['min'] >= $b['min'] && $a['max'] <= $b['max']) {
                            $issues[] = ['level' => 'warning', 'message' => 'Hay líneas redundantes de una misma estadística del jugador.'];
                            break 2;
                        }
                    }
                }
            }
        }

        return $issues;
    }

    private function winningInterval(array $leg): array
    {
        $line = (float) $leg['line'];

        return match ($leg['selection']) {
            'over' => ['min' => floor($line) + 1, 'max' => INF],
            'at_least' => ['min' => ceil($line), 'max' => INF],
            'under' => ['min' => -INF, 'max' => ceil($line) - 1],
            default => ['min' => -INF, 'max' => INF],
        };
    }

    private function gridCompatibility(string $league, string $family, array $legs): array
    {
        $limit = $league === 'nfl' ? max(100, min(200, (int) ceil(collect($legs)->map(fn (array $leg): float => abs((float) ($leg['line'] ?? 0)))->max()) + 2)) : ($family === 'score' ? 35 : 105);
        $feasible = false;
        $exclusive = [];
        $won = array_fill(0, count($legs), false);
        for ($home = 0; $home <= $limit; $home++) {
            for ($away = 0; $away <= $limit; $away++) {
                $wins = array_map(fn (array $leg): bool => ($league === 'nfl' ? $this->nfl->outcome($leg, $home, $away, []) : $this->football->teamOutcome($leg, $home, $away)) === 'won', $legs);
                if (! in_array(false, $wins, true)) {
                    $feasible = true;
                }
                foreach ($wins as $i => $first) {
                    if ($first) {
                        $won[$i] = true;
                        foreach ($wins as $j => $second) {
                            if ($i !== $j && ! $second) {
                                $exclusive[$i.'|'.$j] = true;
                            }
                        }
                    }
                }
            }
        }
        foreach ($won as $i => $first) {
            foreach ($won as $j => $second) {
                if ($i !== $j && $first && $second && ! isset($exclusive[$i.'|'.$j])) {
                    return ['feasible' => $feasible, 'redundant' => true];
                }
            }
        }

        return ['feasible' => $feasible, 'redundant' => false];
    }

    private function groupProbability(array $catalog, array $legs): array
    {
        if (count($legs) === 1) {
            $estimate = $legs[0]['estimate'];

            return ['method' => 'individual_model', 'sample' => $estimate['sample_player'] ?? ($estimate !== null ? min($estimate['sample_home'] ?? 0, $estimate['sample_away'] ?? 0) : null),
                'distribution' => $estimate === null ? null : ['win' => $estimate['win_probability'], 'loss' => $estimate['loss_probability'], 'refund' => $estimate['push_probability'], 'partial' => 0.0]];
        }
        $model = $catalog['model'];
        if ($catalog['game'] instanceof NflGame && collect($legs)->every(fn (array $leg): bool => in_array($leg['market'], self::NFL_SCORE, true))) {
            return $this->nflProbability($catalog['game'], $legs, $model);
        }
        if (! ($catalog['game'] instanceof NflGame) && collect($legs)->every(fn (array $leg): bool => in_array($leg['market'], self::FOOTBALL_SCORE, true))) {
            return $this->footballProbability($legs, $model);
        }

        return ['method' => 'insufficient', 'sample' => null, 'distribution' => null];
    }

    private function footballProbability(array $legs, ?array $model): array
    {
        if ($model === null || ($model['sample_league'] ?? 0) < FootballGoalModel::MINIMUM_LEAGUE_MATCHES || ! is_numeric($model['expected_home_goals'] ?? null) || ! is_numeric($model['expected_away_goals'] ?? null)) {
            return ['method' => 'football_poisson', 'sample' => null, 'distribution' => null];
        }
        $mass = ['win' => 0.0, 'loss' => 0.0, 'refund' => 0.0, 'partial' => 0.0];
        $marginals = array_fill(0, count($legs), 0.0);
        $home = $this->goals->distribution((float) $model['expected_home_goals']);
        $away = $this->goals->distribution((float) $model['expected_away_goals']);
        foreach ($home as $h => $hp) {
            foreach ($away as $a => $ap) {
                $results = array_map(fn (array $leg): string => $this->football->teamOutcome($leg, $h, $a), $legs);
                $mass[$this->scenario($results)] += $hp * $ap;
                foreach ($results as $index => $result) {
                    if ($result === 'won') {
                        $marginals[$index] += $hp * $ap;
                    }
                }
            }
        }

        return ['method' => 'football_poisson', 'sample' => $model['sample_league'], 'distribution' => $mass, 'dependency' => $this->dependency($mass['win'], $marginals)];
    }

    private function nflProbability(NflGame $match, array $legs, ?array $model): array
    {
        if ($model === null || ! is_numeric($model['home_mean'] ?? null) || ! is_numeric($model['away_mean'] ?? null)) {
            return ['method' => 'nfl_residuals', 'sample' => null, 'distribution' => null];
        }
        $cutoff = min(now()->timestamp, $match->kickoff_at->timestamp);
        $stamp = DB::table('nfl_model_games')->where('season', '<', $match->season)->max('imported_at') ?? 'empty';
        $key = config('pixelstats.cache_namespace').':parlay:nfl-residuals:'.$match->season.':'.hash('sha256', $stamp.'|'.NflAdvancedModel::VERSION);
        $pairs = Cache::remember($key, now()->addHours(12), fn (): array => $this->advanced->validationResidualPairs($match->season, $cutoff));
        $count = count($pairs);
        if ($count < 100) {
            return ['method' => 'nfl_residuals', 'sample' => $count, 'distribution' => null];
        }
        $mass = ['win' => 0.0, 'loss' => 0.0, 'refund' => 0.0, 'partial' => 0.0];
        $marginals = array_fill(0, count($legs), 0.0);
        foreach ($pairs as $pair) {
            $home = max(0, (int) round($model['home_mean'] + $pair['home']));
            $away = max(0, (int) round($model['away_mean'] + $pair['away']));
            $results = array_map(fn (array $leg): string => $this->nfl->outcome($leg, $home, $away, []), $legs);
            $mass[$this->scenario($results)]++;
            foreach ($results as $index => $result) {
                if ($result === 'won') {
                    $marginals[$index]++;
                }
            }
        }
        $distribution = array_map(fn ($value): float => $value / $count, $mass);

        return ['method' => 'nfl_residuals', 'sample' => $count, 'distribution' => $distribution, 'dependency' => $this->dependency($distribution['win'], array_map(fn ($value): float => $value / $count, $marginals))];
    }

    private function dependency(float $jointWin, array $probabilities): array
    {
        $independent = array_product($probabilities);

        return ['independent_reference' => $independent, 'difference' => $jointWin - $independent];
    }

    private function scenario(array $results): string
    {
        return match (true) {
            in_array('lost', $results, true) => 'loss',
            ! in_array('push', $results, true) => 'win',
            ! in_array('won', $results, true) => 'refund',
            default => 'partial',
        };
    }

    private function combine(array $groups): array
    {
        $win = 1.0;
        $noLoss = 1.0;
        $refund = 1.0;
        foreach ($groups as $group) {
            $win *= $group['win'];
            $noLoss *= max(0, 1 - $group['loss']);
            $refund *= $group['refund'];
        }

        return ['win' => min(1, max(0, $win)), 'loss' => min(1, max(0, 1 - $noLoss)), 'refund' => min(1, max(0, $refund)), 'partial' => max(0, $noLoss - $win - $refund)];
    }

    private function valuation(?array $distribution, ?float $odds): array
    {
        $fair = null;
        $conservative = null;
        $expected = null;
        $range = null;
        if ($distribution !== null && $distribution['win'] > 0) {
            $conservative = 1 + $distribution['loss'] / $distribution['win'];
            if ($distribution['partial'] <= 0.000001) {
                $fair = $conservative;
            }
        }
        if ($odds !== null && $distribution !== null) {
            $base = $distribution['win'] * ($odds - 1) - $distribution['loss'];
            if ($distribution['partial'] <= 0.000001) {
                $expected = $base;
            } else {
                $range = ['min' => $base, 'max' => $base + $distribution['partial'] * ($odds - 1)];
            }
        }

        return ['combined_odds' => $odds, 'implied_probability' => $odds === null ? null : 1 / $odds,
            'fair_odds' => $fair, 'conservative_fair_odds' => $conservative, 'expected_return' => $expected, 'return_range' => $range,
            'value' => $expected === null ? 'undetermined' : ($expected > 0.000001 ? 'positive' : ($expected < -0.000001 ? 'negative' : 'neutral'))];
    }
}
