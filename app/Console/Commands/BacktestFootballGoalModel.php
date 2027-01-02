<?php

namespace App\Console\Commands;

use App\Services\FootballGoalModel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:football-backtest {--validation=2023 : Temporada de ajuste} {--test=2024 : Temporada posterior de prueba}')]
#[Description('Ajusta y evalúa Poisson cronológicamente con marcadores históricos de Premier League')]
class BacktestFootballGoalModel extends Command
{
    protected $aliases = ['strataz:football-backtest'];

    public function handle(FootballGoalModel $model): int
    {
        $validationSeason = (int) $this->option('validation');
        $testSeason = (int) $this->option('test');
        if ($validationSeason >= $testSeason || $validationSeason < 1992) {
            $this->error('La temporada de prueba debe ser posterior a la de ajuste.');

            return self::FAILURE;
        }
        $history = $model->history();
        $validation = [];
        foreach ([2, 5, 10, 20, 40] as $prior) {
            $validation[$prior] = $this->evaluate($model, $history, $validationSeason, $prior);
        }
        if ($validation[2]['count'] < 300) {
            $this->error('Se necesitan al menos 300 partidos evaluables en la temporada de ajuste, además del histórico previo.');

            return self::FAILURE;
        }
        uasort($validation, fn (array $left, array $right): int => $left['score'] <=> $right['score']);
        $prior = array_key_first($validation);
        $this->info('Ajuste '.$validationSeason.'/'.($validationSeason + 1).' (Brier, menor es mejor)');
        $this->table(['Peso previo', 'Partidos', '1X2', 'Total goles', 'Ambos marcan', 'Promedio'], collect($validation)->map(fn (array $metrics, int $prior): array => $this->row((string) $prior, $metrics))->values()->all());
        $this->line('Peso previo seleccionado: '.$prior.'.');
        $test = $this->evaluate($model, $history, $testSeason, $prior);
        $baseline = $this->evaluate($model, $history, $testSeason, $prior, baseline: true);
        if ($test['count'] < 300) {
            $this->error('Se necesitan al menos 300 partidos evaluables en la temporada de prueba.');

            return self::FAILURE;
        }
        $this->info('Prueba independiente '.$testSeason.'/'.($testSeason + 1));
        $this->table(['Modelo', 'Partidos', '1X2', 'Total goles', 'Ambos marcan', 'Promedio'], [
            $this->row('Poisson equipos', $test), $this->row('Poisson liga', $baseline),
        ]);
        $this->table(['Línea', 'Brier modelo', 'Brier liga'], collect(['1.5', '2.5', '3.5'])->map(fn (string $line): array => [
            $line, round($test['lines'][$line], 4), round($baseline['lines'][$line], 4),
        ])->all());
        $this->line('Acierto del resultado 1X2 más probable: '.round(100 * $test['accuracy'], 1).'%.');
        $this->line('Error de calibración por grupos de 10 puntos porcentuales (ECE) — 1X2: '.round($test['ece']['result'], 4)
            .', total 2.5: '.round($test['ece']['total'], 4).', ambos marcan: '.round($test['ece']['both'], 4).'.');
        $this->line('Peso previo utilizado en producción: '.FootballGoalModel::PRIOR_GAMES.'.');

        return self::SUCCESS;
    }

    private function row(string $label, array $metrics): array
    {
        return [$label, $metrics['count'], round($metrics['result'], 4), round($metrics['total'], 4), round($metrics['both'], 4), round($metrics['score'], 4)];
    }

    private function evaluate(FootballGoalModel $model, array $history, int $season, int $prior, bool $baseline = false): array
    {
        $count = 0;
        $correct = 0;
        $resultLoss = 0.0;
        $bothLoss = 0.0;
        $lineLoss = ['1.5' => 0.0, '2.5' => 0.0, '3.5' => 0.0];
        $bins = ['result' => [], 'total' => [], 'both' => []];
        foreach ($history as $match) {
            if ($match['season'] !== $season) {
                continue;
            }
            $prediction = $model->estimate($history, $match['home'], $match['away'], $match['kickoff'], $prior, $match['id']);
            if ($prediction === null) {
                continue;
            }
            $probabilities = $baseline ? $model->probabilities($prediction['league_home_goals'], $prediction['league_away_goals']) : $prediction['probabilities'];
            $outcome = $match['home_goals'] > $match['away_goals'] ? 'home' : ($match['home_goals'] === $match['away_goals'] ? 'draw' : 'away');
            $count++;
            $result = $probabilities['result_1x2'];
            $correct += (int) (array_search(max($result), $result, true) === $outcome);
            foreach ($result as $selection => $probability) {
                $actual = (int) ($selection === $outcome);
                $resultLoss += ($probability - $actual) ** 2 / 3;
                $this->recordCalibration($bins['result'], $probability, $actual);
            }
            foreach ($lineLoss as $line => &$loss) {
                $probability = $probabilities['goals_total'][$line]['over'];
                $actual = (int) ((float) $line < $match['home_goals'] + $match['away_goals']);
                $loss += ($probability - $actual) ** 2;
                if ($line === '2.5') {
                    $this->recordCalibration($bins['total'], $probability, $actual);
                }
            }
            unset($loss);
            $probability = $probabilities['both_score']['yes'];
            $actual = (int) ($match['home_goals'] > 0 && $match['away_goals'] > 0);
            $bothLoss += ($probability - $actual) ** 2;
            $this->recordCalibration($bins['both'], $probability, $actual);
        }
        $denominator = max(1, $count);
        $resultLoss /= $denominator;
        $bothLoss /= $denominator;
        $lines = array_map(fn (float $loss): float => $loss / $denominator, $lineLoss);
        $totalLoss = array_sum($lines) / count($lines);
        $ece = array_map(function (array $groups): float {
            $count = array_sum(array_column($groups, 'count'));

            return $count === 0 ? 0.0 : array_sum(array_map(fn (array $bin): float => abs($bin['forecast'] - $bin['actual']), $groups)) / $count;
        }, $bins);

        return [
            'count' => $count, 'result' => $resultLoss, 'total' => $totalLoss, 'both' => $bothLoss,
            'lines' => $lines, 'score' => ($resultLoss + $totalLoss + $bothLoss) / 3, 'accuracy' => $correct / $denominator, 'ece' => $ece,
        ];
    }

    private function recordCalibration(array &$bins, float $probability, int $actual): void
    {
        $index = min(9, (int) floor($probability * 10));
        $bin = $bins[$index] ?? ['count' => 0, 'forecast' => 0.0, 'actual' => 0];
        $bin['count']++;
        $bin['forecast'] += $probability;
        $bin['actual'] += $actual;
        $bins[$index] = $bin;
    }
}
