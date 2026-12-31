<?php

namespace App\Services;

class ProbabilityCalibration
{
    public function fit(array $observations): ?array
    {
        if (count($observations) < 100) {
            return null;
        }
        $intercept = 0.0;
        $slope = 1.0;
        $penalty = 12.0;
        for ($iteration = 0; $iteration < 20; $iteration++) {
            $gradientIntercept = $penalty * $intercept;
            $gradientSlope = $penalty * ($slope - 1);
            $hessianIntercept = $penalty;
            $hessianSlope = $penalty;
            $cross = 0.0;
            foreach ($observations as $observation) {
                $logit = $this->logit($observation['probability']);
                $probability = $this->logistic($intercept + $slope * $logit);
                $error = $probability - $observation['outcome'];
                $variance = $probability * (1 - $probability);
                $gradientIntercept += $error;
                $gradientSlope += $error * $logit;
                $hessianIntercept += $variance;
                $hessianSlope += $variance * $logit ** 2;
                $cross += $variance * $logit;
            }
            $determinant = $hessianIntercept * $hessianSlope - $cross ** 2;
            $deltaIntercept = ($hessianSlope * $gradientIntercept - $cross * $gradientSlope) / $determinant;
            $deltaSlope = ($hessianIntercept * $gradientSlope - $cross * $gradientIntercept) / $determinant;
            $intercept = max(-2, min(2, $intercept - $deltaIntercept));
            $slope = max(0.15, min(3, $slope - $deltaSlope));
            if (abs($deltaIntercept) + abs($deltaSlope) < 0.000001) {
                break;
            }
        }

        return ['intercept' => round($intercept, 6), 'slope' => round($slope, 6), 'sample' => count($observations)];
    }

    public function apply(float $probability, ?array $calibration): float
    {
        return $calibration === null ? $probability : $this->logistic($calibration['intercept'] + $calibration['slope'] * $this->logit($probability));
    }

    private function logit(float $probability): float
    {
        $p = min(0.9999, max(0.0001, $probability));

        return log($p / (1 - $p));
    }

    private function logistic(float $value): float
    {
        return 1 / (1 + exp(-$value));
    }
}
