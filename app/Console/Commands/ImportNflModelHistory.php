<?php

namespace App\Console\Commands;

use App\Services\NflAdvancedModel;
use App\Services\PlatformMonitor;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

#[Signature('pixelstats:nfl-model-history {seasons* : Temporadas NFL, por ejemplo 2022 2023 2024 2025 2026}')]
#[Description('Importa calendarios, resultados y estadísticas semanales abiertas de nflverse para el modelo NFL')]
class ImportNflModelHistory extends Command
{
    protected $aliases = ['strataz:nfl-model-history'];

    private const BASE_URL = 'https://github.com/nflverse/nflverse-data/releases/download/';

    public function handle(): int
    {
        $seasons = array_values(array_unique($this->argument('seasons')));
        foreach ($seasons as $season) {
            if (! preg_match('/^\d{4}$/D', $season) || (int) $season < 2001 || (int) $season > now('UTC')->year) {
                $this->error('Temporada inválida: '.$season);

                return self::FAILURE;
            }
        }

        try {
            $schedule = $this->download('schedules/games.csv');
            $success = true;
            foreach ($seasons as $season) {
                try {
                    $this->importSeason((int) $season, $schedule);
                } catch (Throwable $exception) {
                    $this->error($season.': '.$exception->getMessage());
                    $success = false;
                }
            }

            return $success ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function importSeason(int $season, string $schedule): void
    {
        $games = [];
        foreach ($this->records($schedule) as $row) {
            if ((int) $row['season'] !== $season || ! in_array($row['game_type'], ['REG', 'WC', 'DIV', 'CON', 'SB'], true)
                || ! preg_match('/^\d{2}:\d{2}$/D', $row['gametime'] ?? '') || blank($row['game_id'] ?? null)) {
                continue;
            }
            $kickoff = CarbonImmutable::parse($row['gameday'].' '.$row['gametime'], 'America/New_York')->utc();
            $home = NflAdvancedModel::teamCode($row['home_team']);
            $away = NflAdvancedModel::teamCode($row['away_team']);
            if ($home === null || $away === null || $home === $away) {
                continue;
            }
            $completed = $kickoff->lt(now('UTC')) && is_numeric($row['home_score']) && is_numeric($row['away_score']);
            $games[$row['game_id']] = [
                'game_id' => $row['game_id'], 'season' => $season, 'kickoff_at' => $kickoff->toDateTimeString(),
                'home_team' => $home, 'away_team' => $away, 'neutral_site' => $row['location'] === 'Neutral',
                'home_points' => $completed ? (int) $row['home_score'] : null, 'away_points' => $completed ? (int) $row['away_score'] : null,
                'home_stats' => null, 'away_stats' => null, 'roof' => $row['roof'] ?: null,
                'temperature_c' => $completed && is_numeric($row['temp']) ? ((float) $row['temp'] - 32) * 5 / 9 : null,
                'wind_kmh' => $completed && is_numeric($row['wind']) ? (float) $row['wind'] * 1.609344 : null,
                'spread_line' => $completed && is_numeric($row['spread_line']) ? (float) $row['spread_line'] : null,
                'total_line' => $completed && is_numeric($row['total_line']) ? (float) $row['total_line'] : null,
                'imported_at' => now('UTC')->toDateTimeString(),
            ];
        }
        if ($games === []) {
            throw new RuntimeException('No hay partidos válidos en el calendario.');
        }

        $teamCsv = $this->download('stats_team/stats_team_week_'.$season.'.csv');
        foreach ($this->records($teamCsv) as $row) {
            $id = $row['game_id'];
            if (! isset($games[$id]) || $games[$id]['home_points'] === null) {
                continue;
            }
            $team = NflAdvancedModel::teamCode($row['team']);
            $side = $games[$id]['home_team'] === $team ? 'home' : ($games[$id]['away_team'] === $team ? 'away' : null);
            $plays = (int) $row['attempts'] + (int) $row['sacks_suffered'] + (int) $row['carries'];
            if ($side === null || $plays <= 0 || ! is_numeric($row['passing_epa']) || ! is_numeric($row['rushing_epa'])) {
                continue;
            }
            $games[$id][$side.'_stats'] = json_encode([
                'passing_yards' => (int) $row['passing_yards'] + (int) $row['sack_yards_lost'],
                'rushing_yards' => (int) $row['rushing_yards'],
                'touchdowns' => (int) $row['passing_tds'] + (int) $row['rushing_tds'],
                'epa_per_play' => ((float) $row['passing_epa'] + (float) $row['rushing_epa']) / $plays,
            ], JSON_THROW_ON_ERROR);
        }

        $playerCsv = $this->download('stats_player/stats_player_week_'.$season.'.csv');
        $players = [];
        foreach ($this->records($playerCsv) as $row) {
            $id = $row['game_id'];
            if (! isset($games[$id]) || $games[$id]['home_points'] === null || ! in_array($row['position'], ['QB', 'RB', 'FB', 'WR', 'TE'], true) || blank($row['player_id']) || blank($row['player_display_name'])) {
                continue;
            }
            $team = NflAdvancedModel::teamCode($row['team']);
            if (! in_array($team, [$games[$id]['home_team'], $games[$id]['away_team']], true)) {
                continue;
            }
            $stats = [];
            foreach (['passing_yards', 'passing_tds', 'completions', 'passing_interceptions', 'carries', 'rushing_yards', 'receiving_yards', 'receptions', 'targets', 'rushing_tds', 'receiving_tds', 'special_teams_tds'] as $field) {
                $stats[$field] = is_numeric($row[$field] ?? null) ? (int) $row[$field] : null;
            }
            $players[$id.'|'.$row['player_id']] = [
                'game_id' => $id, 'player_id' => $row['player_id'], 'player_name' => $row['player_display_name'],
                'player_key' => NflAdvancedModel::playerKey($row['player_display_name']), 'team' => $team,
                'position' => $row['position'], 'stats' => json_encode($stats, JSON_THROW_ON_ERROR),
            ];
        }

        $complete = count(array_filter($games, fn (array $game): bool => $game['home_points'] !== null && $game['home_stats'] !== null && $game['away_stats'] !== null));
        if ($complete === 0 || $players === []) {
            throw new RuntimeException('No se recibieron estadísticas completas de equipos y jugadores.');
        }

        DB::transaction(function () use ($games, $players, $season): void {
            $stored = DB::table('nfl_model_games')->where('season', $season)->lockForUpdate()->get()->keyBy('game_id');
            foreach ($games as $id => $game) {
                $previous = $stored->get($id);
                if ($previous !== null && $previous->home_points !== null && $previous->away_points !== null && $previous->home_stats !== null && $previous->away_stats !== null
                    && ($game['home_points'] === null || $game['away_points'] === null || $game['home_stats'] === null || $game['away_stats'] === null)) {
                    $games[$id] = (array) $previous;
                }
            }
            foreach (array_chunk(array_values($games), 150) as $batch) {
                DB::table('nfl_model_games')->upsert($batch, ['game_id'], array_diff(array_keys($batch[0]), ['game_id']));
            }
            foreach (array_chunk(array_values($players), 300) as $batch) {
                DB::table('nfl_model_player_games')->upsert($batch, ['game_id', 'player_id'], ['player_name', 'player_key', 'team', 'position', 'stats']);
            }
        }, 3);
        $this->info($season.': '.$complete.' partidos con marcador y estadísticas de ambos equipos; '.count($players).' registros de jugadores.');
    }

    private function download(string $path): string
    {
        return app(PlatformMonitor::class)->provider('nflverse', explode('/', $path, 2)[0], function () use ($path): string {
            $response = Http::withOptions(['verify' => config('pixelstats.ca_bundle') ?: true])->connectTimeout(10)->timeout(90)->get(self::BASE_URL.$path);
            if (! $response->successful()) {
                throw new RuntimeException('No se pudo descargar '.$path.' (HTTP '.$response->status().').');
            }

            return $response->body();
        });
    }

    private function records(string $csv): Generator
    {
        $stream = fopen('php://temp', 'w+');
        fwrite($stream, $csv);
        rewind($stream);
        try {
            $header = fgetcsv($stream, escape: '');
            while (($values = fgetcsv($stream, escape: '')) !== false) {
                if (count($header) === count($values)) {
                    yield array_combine($header, $values);
                }
            }
        } finally {
            fclose($stream);
        }
    }
}
