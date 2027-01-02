<?php

namespace App\Console\Commands;

use App\Services\ProviderClient;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

#[Signature('pixelstats:football-history {seasons* : Años iniciales de temporadas completas, por ejemplo 2022 2023 2024}')]
#[Description('Importa marcadores históricos de Premier League para el modelo de goles')]
class ImportFootballGoalHistory extends Command
{
    protected $aliases = ['strataz:football-history'];

    public function handle(ProviderClient $providers): int
    {
        $seasons = array_unique($this->argument('seasons'));
        foreach ($seasons as $season) {
            if (! preg_match('/^\d{4}$/D', $season) || (int) $season < 1992 || (int) $season >= now('UTC')->year) {
                $this->error('Indica años iniciales de temporadas históricas válidas.');

                return self::FAILURE;
            }
        }

        $success = true;
        foreach ($seasons as $season) {
            $result = $providers->football('fixtures', ['league' => config('pixelstats.football.league'), 'season' => (int) $season], 1440);
            if ($result['error'] !== null) {
                $this->error($season.': '.$result['error']);
                $success = false;

                continue;
            }

            $rows = [];
            foreach ($result['data'] as $row) {
                $home = data_get($row, 'score.fulltime.home');
                $away = data_get($row, 'score.fulltime.away');
                $id = data_get($row, 'fixture.id');
                $timestamp = data_get($row, 'fixture.timestamp');
                $homeTeam = data_get($row, 'teams.home.id');
                $awayTeam = data_get($row, 'teams.away.id');
                if ((int) data_get($row, 'league.id') !== (int) config('pixelstats.football.league')
                    || (int) data_get($row, 'league.season') !== (int) $season || data_get($row, 'fixture.status.short') !== 'FT'
                    || ! is_int($home) || ! is_int($away) || $home < 0 || $away < 0 || $home > 30 || $away > 30
                    || ! is_int($id) || $id <= 0 || ! is_int($timestamp) || $timestamp <= 0
                    || ! is_int($homeTeam) || ! is_int($awayTeam) || $homeTeam <= 0 || $awayTeam <= 0 || $homeTeam === $awayTeam
                    || $timestamp >= now('UTC')->subDay()->timestamp) {
                    continue;
                }
                $rows[$id] = [
                    'external_id' => $id, 'season' => (int) $season, 'home_team_external_id' => $homeTeam,
                    'away_team_external_id' => $awayTeam, 'kickoff_at' => CarbonImmutable::createFromTimestampUTC($timestamp)->toDateTimeString(),
                    'home_goals' => $home, 'away_goals' => $away, 'imported_at' => now('UTC')->toDateTimeString(),
                ];
            }
            if ($rows === []) {
                $this->error($season.': no se obtuvieron marcadores finales válidos.');
                $success = false;

                continue;
            }
            DB::transaction(function () use ($rows): void {
                foreach (array_chunk(array_values($rows), 100) as $chunk) {
                    DB::table('football_goal_results')->upsert($chunk, ['external_id'], [
                        'season', 'home_team_external_id', 'away_team_external_id', 'kickoff_at', 'home_goals', 'away_goals', 'imported_at',
                    ]);
                }
            }, 3);
            $this->info($season.': '.count($rows).' resultados válidos almacenados.');
            if (count($rows) !== 380) {
                $this->warn('Temporada incompleta: se conservaron únicamente los marcadores disponibles.');
                $success = false;
            }
        }

        return $success ? self::SUCCESS : self::FAILURE;
    }
}
