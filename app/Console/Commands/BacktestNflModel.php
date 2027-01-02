<?php

namespace App\Console\Commands;

use App\Services\MarketEstimateService;
use App\Services\NflAdvancedModel;
use App\Services\ProbabilityCalibration;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('pixelstats:nfl-backtest {--validation=2023 : Temporada de ajuste} {--test=2024 : Temporada independiente de prueba}')]
#[Description('Valida cronológicamente las proyecciones NFL y las compara con el modelo inicial de cinco partidos')]
class BacktestNflModel extends Command
{
    protected $aliases = ['strataz:nfl-backtest'];

    public function handle(NflAdvancedModel $model, MarketEstimateService $estimates): int
    {
        $validationSeason = (int) $this->option('validation');
        $testSeason = (int) $this->option('test');
        if ($testSeason <= $validationSeason) {
            $this->error('La temporada de prueba debe ser posterior al ajuste.');

            return self::FAILURE;
        }
        $examples = $model->examples($model->history());
        $training = array_values(array_filter($examples, fn (array $row): bool => $row['season'] < $validationSeason));
        $validation = array_values(array_filter($examples, fn (array $row): bool => $row['season'] === $validationSeason));
        $test = array_values(array_filter($examples, fn (array $row): bool => $row['season'] === $testSeason));
        if (count($training) < 120 || count($validation) < 200 || count($test) < 200) {
            $this->error('Se necesitan 120 encuentros de entrenamiento y al menos 200 encuentros en cada temporada de validación y prueba.');

            return self::FAILURE;
        }
        $scores = [];
        foreach ([2.0, 10.0, 30.0, 100.0] as $penalty) {
            $fit = $model->fit($training, $penalty);
            $result = $this->evaluate($model, $estimates, $fit, $validation);
            $scores[(int) $penalty] = $result;
        }
        uasort($scores, fn (array $a, array $b): int => $a['brier'] <=> $b['brier']);
        $ridge = (float) array_key_first($scores);
        $this->info('Validación '.$validationSeason.' — Brier menor es mejor');
        $this->table(['Regularización', 'Partidos', 'Brier promedio', 'Moneyline', 'Spread', 'Total'], collect($scores)->map(fn (array $result, int $penalty): array => $this->row((string) $penalty, $result))->values()->all());
        $validationFit = $model->fit($training, $ridge);
        $blends = [];
        foreach ([0.25, 0.5, 0.75, 1.0] as $weight) {
            $blended = $model->blend($validationFit, $weight, $training);
            $blends[(string) $weight] = $this->evaluate($model, $estimates, $blended, $validation);
        }
        uasort($blends, fn (array $a, array $b): int => $a['brier'] <=> $b['brier']);
        $weight = (float) array_key_first($blends);
        $this->table(['Peso modelo avanzado', 'Partidos', 'Brier promedio', 'Moneyline', 'Spread', 'Total'], collect($blends)->map(fn (array $result, $weight): array => $this->row((string) $weight, $result))->values()->all());
        $validationFit = $model->blend($validationFit, $weight, $training);
        $calibration = $model->calibrate($validationFit, $validation);
        $prior = array_values(array_filter($examples, fn (array $row): bool => $row['season'] < $testSeason));
        $fit = [...$model->blend($model->fit($prior, $ridge), $weight, $prior), ...$calibration];

        $paired = array_values(array_filter($test, fn (array $row): bool => $row['legacy'] !== null));
        $advanced = $this->evaluate($model, $estimates, $fit, $paired);
        $completeTest = $this->evaluate($model, $estimates, $fit, $test);
        $legacy = $this->evaluate($model, $estimates, $fit, $paired, legacy: true);
        $this->info('Prueba independiente '.$testSeason.' (misma muestra para ambos modelos)');
        $this->table(['Modelo', 'Partidos', 'Brier promedio', 'Moneyline', 'Spread', 'Total'], [
            $this->row('Regresión regularizada', $advanced), $this->row('Cinco partidos', $legacy),
        ]);
        $this->line('Modelo avanzado en todos los partidos evaluables: '.$completeTest['count'].'; Brier '.round($completeTest['brier'], 4).'.');
        $this->table(['Métrica', 'Modelo avanzado', 'Modelo inicial'], [
            ['Acierto de ganador (sin empates)', round(100 * $advanced['accuracy'], 1).'%', round(100 * $legacy['accuracy'], 1).'%'],
            ['MAE margen de puntos', round($advanced['margin_mae'], 2), round($legacy['margin_mae'], 2)],
            ['MAE total de puntos', round($advanced['total_mae'], 2), round($legacy['total_mae'], 2)],
            ['ECE moneyline', round($advanced['ece'], 4), round($legacy['ece'], 4)],
            ['MAE yardas aéreas por equipo', round($advanced['passing_yards_mae'], 2), '—'],
            ['MAE yardas terrestres por equipo', round($advanced['rushing_yards_mae'], 2), '—'],
            ['MAE touchdowns ofensivos por equipo', round($advanced['touchdowns_mae'], 2), '—'],
        ]);
        $this->line('Regularización seleccionada: '.$ridge.'; configurada: '.NflAdvancedModel::RIDGE.'.');
        $this->line('Peso avanzado seleccionado: '.$weight.'; configurado: '.NflAdvancedModel::ADVANCED_WEIGHT.'.');
        $this->line('Desviación calibrada del margen: '.round($calibration['margin_deviation'], 2).'; del total: '.round($calibration['total_deviation'], 2).'.');
        $this->line('Las líneas históricas son referencias de evaluación; las condiciones meteorológicas observadas son una aproximación al pronóstico prepartido.');
        $playerCalibration = $this->playerBacktest($model, $validationSeason, validation: true);
        $this->line('Calibración de jugadores: '.json_encode($playerCalibration, JSON_UNESCAPED_UNICODE));
        $this->playerBacktest($model, $testSeason, calibrators: $playerCalibration);

        return self::SUCCESS;
    }

    private function row(string $label, array $metrics): array
    {
        return [$label, $metrics['count'], round($metrics['brier'], 4), round($metrics['moneyline'], 4), round($metrics['spread'], 4), round($metrics['total'], 4)];
    }

    private function evaluate(NflAdvancedModel $model, MarketEstimateService $estimates, array $fit, array $games, bool $legacy = false): array
    {
        $losses = ['moneyline' => 0.0, 'spread' => 0.0, 'total' => 0.0];
        $counts = ['moneyline' => 0, 'spread' => 0, 'total' => 0];
        $errors = ['margin_mae' => 0.0, 'total_mae' => 0.0, 'passing_yards_mae' => 0.0, 'rushing_yards_mae' => 0.0, 'touchdowns_mae' => 0.0];
        $correct = 0;
        $decisive = 0;
        $bins = [];
        foreach ($games as $game) {
            $prediction = $legacy ? $game['legacy'] : $model->projection($fit, $game);
            $home = $game['home_result']['points'];
            $away = $game['away_result']['points'];
            $margin = $home - $away;
            $total = $home + $away;
            $predictedMargin = $prediction['home_mean'] - $prediction['away_mean'];
            $predictedTotal = $prediction['home_mean'] + $prediction['away_mean'];
            $errors['margin_mae'] += abs($predictedMargin - $margin);
            $errors['total_mae'] += abs($predictedTotal - $total);
            if (! $legacy) {
                foreach (['home', 'away'] as $side) {
                    foreach (['passing_yards', 'rushing_yards', 'touchdowns'] as $metric) {
                        $errors[$metric.'_mae'] += abs($prediction[$side][$metric] - $game[$side.'_result'][$metric]) / 2;
                    }
                }
            }
            if ($margin !== 0) {
                $decisive++;
                $correct += (int) (($predictedMargin > 0) === ($margin > 0));
            }
            $lines = [
                'moneyline' => ['selection' => 'home', 'line' => null, 'actual' => $margin],
                'spread' => ['selection' => 'home', 'line' => is_numeric($game['spread_line']) ? -(float) $game['spread_line'] : -3.5, 'actual' => $margin - ($game['spread_line'] ?? 3.5)],
                'total' => ['selection' => 'over', 'line' => (float) ($game['total_line'] ?? 44.5), 'actual' => $total - ($game['total_line'] ?? 44.5)],
            ];
            foreach ($lines as $market => $line) {
                $outcome = $line['actual'] <=> 0;
                $estimate = $estimates->estimate(['market' => $market, 'selection' => $line['selection'], 'line' => $line['line'], 'odds' => 2.0], $prediction);
                $pWin = $estimate['win_probability'];
                $pPush = $estimate['push_probability'];
                $pLoss = max(0, 1 - $pWin - $pPush);
                $losses[$market] += (($pWin - (int) ($outcome > 0)) ** 2 + ($pPush - (int) ($outcome === 0)) ** 2 + ($pLoss - (int) ($outcome < 0)) ** 2) / 3;
                $counts[$market]++;
                if ($market === 'moneyline' && $outcome !== 0) {
                    $p = $estimate['conditional_win_probability'];
                    $bin = min(9, (int) floor($p * 10));
                    $bins[$bin] ??= ['forecast' => 0.0, 'actual' => 0.0];
                    $bins[$bin]['forecast'] += $p;
                    $bins[$bin]['actual'] += (int) ($outcome > 0);
                }
            }
        }
        $count = max(1, count($games));
        foreach ($losses as $market => &$loss) {
            $loss /= max(1, $counts[$market]);
        }
        unset($loss);

        return [
            'count' => count($games), ...$losses, 'brier' => array_sum($losses) / 3,
            'accuracy' => $correct / max(1, $decisive),
            'ece' => array_sum(array_map(fn (array $bin): float => abs($bin['forecast'] - $bin['actual']), $bins)) / max(1, $decisive),
            ...array_map(fn (float $error): float => $error / $count, $errors),
        ];
    }

    private function playerBacktest(NflAdvancedModel $model, int $season, bool $validation = false, ?array $calibrators = null): array
    {
        $rows = DB::table('nfl_model_player_games as p')->join('nfl_model_games as g', 'p.game_id', '=', 'g.game_id')
            ->whereBetween('g.season', [$season - 1, $season])->orderBy('g.kickoff_at')->get(['p.player_id', 'p.team', 'p.stats', 'g.kickoff_at', 'g.season']);
        $history = [];
        $metrics = [];
        $observations = [];
        $thresholds = ['Yardas terrestres' => 5, 'Yardas de recepción' => 10, 'Yardas terrestres + yardas de recepción' => 10, 'Recepciones' => 1, 'Touchdowns por jugadores' => 0.15,
            'Acarreos' => 2, 'Player Passing Yards' => 25, 'Player Passing Completions' => 3, 'Player Passing Touchdowns' => 0.3, 'Player Interceptions' => 0.2];
        foreach ($rows as $row) {
            $key = $row->player_id.'|'.$row->team;
            $kickoff = CarbonImmutable::parse($row->kickoff_at, 'UTC')->timestamp;
            $stats = json_decode($row->stats, true);
            $previous = array_values(array_filter($history[$key] ?? [], fn (array $game): bool => $kickoff >= $game['kickoff'] + 8 * 3600 && $game['kickoff'] >= $kickoff - 365 * 86400));
            $recent = array_slice(array_reverse($previous), 0, 12);
            if ((int) $row->season === $season && $recent !== [] && $recent[0]['kickoff'] >= $kickoff - 60 * 86400) {
                $profile = $model->playerProfile(array_column($recent, 'stats'));
                if ($profile !== null) {
                    $actuals = $model->playerMetrics($stats);
                    foreach ($thresholds as $market => $minimum) {
                        $mean = $profile['means'][$market] ?? 0;
                        if ($mean < $minimum || ! is_numeric($actuals[$market] ?? null)) {
                            continue;
                        }
                        $touchdown = $market === 'Touchdowns por jugadores';
                        $line = $touchdown ? 1 : floor($mean) + 0.5;
                        $quote = ['market' => $market, 'selection' => $touchdown ? 'at_least' : 'over', 'line' => $line, 'odds' => 2.0];
                        $estimate = $model->playerEstimate($quote, $profile, calibrate: ! $validation, calibrators: $calibrators);
                        if ($estimate === null) {
                            continue;
                        }
                        $actual = (int) ($actuals[$market] >= $line);
                        $probability = $estimate['conditional_win_probability'];
                        $metrics[$market] ??= ['count' => 0, 'loss' => 0.0, 'mae' => 0.0, 'forecast' => 0.0, 'actual' => 0.0];
                        $metrics[$market]['count']++;
                        $metrics[$market]['loss'] += ($probability - $actual) ** 2;
                        $metrics[$market]['mae'] += abs($mean - $actuals[$market]);
                        $metrics[$market]['forecast'] += $probability;
                        $metrics[$market]['actual'] += $actual;
                        if ($validation) {
                            $referenceLines = $touchdown ? [1] : array_unique([floor(0.7 * $mean) + 0.5, $line, floor(1.3 * $mean) + 0.5]);
                            foreach ($referenceLines as $referenceLine) {
                                $reference = $model->playerEstimate([...$quote, 'line' => $referenceLine], $profile, calibrate: false);
                                $observations[$market][] = ['probability' => $reference['conditional_win_probability'], 'outcome' => (int) ($actuals[$market] >= $referenceLine)];
                            }
                        }
                    }
                }
            }
            $history[$key][] = ['kickoff' => $kickoff, 'stats' => $stats];
            $history[$key] = array_slice($history[$key], -16);
        }
        $this->info('Proyecciones individuales '.$season.' (condicionadas a participación; líneas de referencia calculadas con historial previo)');
        $this->table(['Mercado', 'Muestras', 'Brier', 'MAE', 'Prob. media', 'Frecuencia real'], collect($metrics)->map(fn (array $row, string $market): array => [
            $market, $row['count'], round($row['loss'] / $row['count'], 4), round($row['mae'] / $row['count'], 2),
            round($row['forecast'] / $row['count'], 3), round($row['actual'] / $row['count'], 3),
        ])->values()->all());

        return array_map(fn (array $rows): ?array => app(ProbabilityCalibration::class)->fit($rows), $observations);
    }
}
