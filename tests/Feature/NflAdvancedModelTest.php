<?php

namespace Tests\Feature;

use App\Models\NflGame;
use App\Models\NflTeam;
use App\Services\MarketEstimateService;
use App\Services\MatchAnalysisService;
use App\Services\NflAdvancedModel;
use App\Services\NflDataService;
use App\Services\ProbabilityCalibration;
use App\Services\ProviderClient;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NflAdvancedModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_import_preserves_real_source_identity_and_is_idempotent(): void
    {
        $schedule = "game_id,season,game_type,gameday,gametime,home_team,away_team,home_score,away_score,location,roof,temp,wind,spread_line,total_line\n2024_01_BAL_CIN,2024,REG,2024-09-08,13:00,CIN,BAL,24,17,Home,outdoors,68,10,3,44\n2024_01_BUF_KC,2024,REG,2024-09-08,13:00,KC,BUF,20,17,Home,outdoors,68,10,3,44\n";
        $team = "game_id,team,attempts,sacks_suffered,carries,passing_epa,rushing_epa,passing_yards,sack_yards_lost,rushing_yards,passing_tds,rushing_tds\n2024_01_BAL_CIN,CIN,30,2,25,8,4,240,-10,115,2,1\n2024_01_BAL_CIN,BAL,28,3,29,-3,4,200,-15,130,1,1\n2024_01_BUF_KC,KC,30,2,25,8,4,240,-10,115,2,1\n2024_01_BUF_KC,BUF,28,3,29,-3,4,200,-15,130,1,1\n";
        $players = "game_id,team,position,player_id,player_display_name,passing_yards,passing_tds,completions,passing_interceptions,carries,rushing_yards,receiving_yards,receptions,targets,rushing_tds,receiving_tds,special_teams_tds\n2024_01_BAL_CIN,CIN,WR,00-test,Example Receiver,0,0,0,0,0,0,72,5,8,0,1,0\n";
        Http::preventStrayRequests();
        $partial = false;
        Http::fake([
            'https://github.com/nflverse/nflverse-data/releases/download/schedules/games.csv' => Http::response($schedule),
            'https://github.com/nflverse/nflverse-data/releases/download/stats_team/stats_team_week_2024.csv' => function () use (&$partial, $team) {
                return Http::response($partial ? str_replace("2024_01_BAL_CIN,BAL,28,3,29,-3,4,200,-15,130,1,1\n", '', $team) : $team);
            },
            'https://github.com/nflverse/nflverse-data/releases/download/stats_player/stats_player_week_2024.csv' => Http::response($players),
        ]);
        $this->artisan('pixelstats:nfl-model-history', ['seasons' => ['2024']])->assertSuccessful();
        $partial = true;
        $this->artisan('pixelstats:nfl-model-history', ['seasons' => ['2024']])->assertSuccessful();
        $this->assertDatabaseCount('nfl_model_games', 2);
        $this->assertDatabaseCount('nfl_model_player_games', 1);
        $row = DB::table('nfl_model_games')->where('game_id', '2024_01_BAL_CIN')->first();
        $this->assertSame('2024-09-08 17:00:00', $row->kickoff_at);
        $this->assertEqualsWithDelta(20, $row->temperature_c, 0.01);
        $this->assertEqualsWithDelta(16.09344, $row->wind_kmh, 0.01);
        $this->assertSame(230, json_decode($row->home_stats, true)['passing_yards']);
        $this->assertSame(185, json_decode($row->away_stats, true)['passing_yards']);
    }

    public function test_model_uses_only_available_history_and_connects_to_ai_candidates(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 06:00:00', 'UTC'));
        $this->seedHistory();
        $game = $this->game();
        $quote = ['id' => hash('sha256', 'nfl-test'), 'market' => 'moneyline', 'selection' => 'home', 'line' => null, 'odds' => 1.9, 'bookmaker' => 'Fixture', 'observed_at' => now()->toIso8601String()];
        $game->update(['detail' => ['odds' => ['markets' => [$quote], 'player' => []], 'weather' => ['roof' => 'outdoor', 'forecast' => ['temperature_c' => 0, 'wind_kmh' => 25, 'observed_at' => now()->toIso8601String(), 'time' => $game->kickoff_at->utc()->startOfHour()->toIso8601String()]]]]);
        $service = app(NflAdvancedModel::class);
        $original = $service->predict($game, $game->detail);
        $this->assertNotNull($original);
        $this->assertSame(NflAdvancedModel::VERSION, $original['version']);
        $this->assertTrue($original['weather_applied']);
        $this->assertGreaterThan(120, $original['training_games']);
        $this->assertGreaterThan(0, $original['home']['passing_yards']);

        // A result from a game that has only just started is not available.
        DB::table('nfl_model_games')->insert($this->row('too-recent', 2026, now()->subHour()->toDateTimeString(), 'CIN', 'BAL', 99, 0));
        $later = $service->predict($game, $game->detail);
        $this->assertSame($original['home_mean'], $later['home_mean']);
        $this->assertSame($original['away_mean'], $later['away_mean']);
        $closed = $game->detail;
        $closed['weather']['roof'] = 'fixed';
        $this->assertFalse($service->predict($game, $closed)['weather_applied']);

        $provider = $this->mock(ProviderClient::class);
        $provider->shouldReceive('sports')->andReturn(['data' => [], 'error' => null, 'fetched_at' => now()->toIso8601String()]);
        $provider->shouldReceive('weather')->andReturn(['data' => [], 'error' => null, 'fetched_at' => now()->toIso8601String()]);
        $provider->shouldReceive('search')->andReturn(['data' => [], 'error' => null]);
        $provider->shouldReceive('generate')->once()->andReturnUsing(function (string $instructions, array $context): array {
            $this->assertSame(NflAdvancedModel::VERSION, $context['sports_data']['point_model']['version']);
            $this->assertContains('nflverse', $context['source_ids']);
            $this->assertNotContains('unavailable-player', array_column($context['available_markets'], 'id'));
            $candidate = $context['available_markets'][0];
            $this->assertSame(NflAdvancedModel::VERSION, $candidate['estimate']['version']);

            return [
                'headline' => 'Proyección', 'summary' => 'Análisis', 'factors' => [], 'risks' => [], 'context' => [], 'comparisons' => [], 'recent_games' => [],
                'picks' => [['candidate_id' => $candidate['id'], 'reasoning' => 'Modelo histórico.', 'risk' => 'Variabilidad.', 'source_refs' => ['nflverse']]],
                'parlay' => null,
            ];
        });
        $detail = app(NflDataService::class)->detail($game);
        $this->assertSame(NflAdvancedModel::VERSION, $detail['point_model']['version']);
        $this->assertSame(NflAdvancedModel::VERSION, $detail['odds']['markets'][0]['estimate']['version']);
        $detail['odds']['player'][] = ['id' => 'unavailable-player', 'market' => 'Recepciones', 'selection' => 'over', 'line' => 3.5, 'player_name' => 'Player Out', 'odds' => 1.80, 'bookmaker' => 'Fixture', 'observed_at' => now()->toIso8601String()];
        $detail['point_model']['player_projections']['playerout'] = ['available' => false, 'injury_status' => 'Out'];
        $analysis = app(MatchAnalysisService::class)->generate($game, $detail);
        $this->assertSame(NflAdvancedModel::VERSION, $analysis->picks->first()->legs[0]['estimate']['version']);
    }

    public function test_player_model_excludes_future_results_and_marks_unavailable_players(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-31 06:00:00', 'UTC'));
        $game = $this->game();
        for ($i = 0; $i < 7; $i++) {
            $date = $i === 6 ? now()->addHours(2) : now()->subDays(5 + $i * 3);
            DB::table('nfl_model_games')->insert($this->row('p'.$i, 2026, $date->toDateTimeString(), 'CIN', 'BAL', 20, 17));
            DB::table('nfl_model_player_games')->insert([
                'game_id' => 'p'.$i, 'player_id' => 'test-receiver', 'player_name' => "Ja'Marr Chase",
                'player_key' => NflAdvancedModel::playerKey("Ja'Marr Chase"), 'position' => 'WR', 'team' => 'CIN',
                'stats' => json_encode(['rushing_yards' => 0, 'receiving_yards' => $i === 6 ? 999 : 80, 'receptions' => 5, 'carries' => 0, 'rushing_tds' => 0, 'receiving_tds' => $i % 2, 'special_teams_tds' => 0]),
            ]);
        }
        $quote = ['player_name' => "Ja'Marr Chase", 'market' => 'Yardas de recepción', 'selection' => 'over', 'line' => 79.5, 'odds' => 1.8];
        $data = ['odds' => ['player' => [$quote]]];
        $model = app(NflAdvancedModel::class);
        $profiles = $model->playerProjections($game, $data, 'CIN', 'BAL', now()->timestamp);
        $profile = $profiles['jamarrchase'];
        $this->assertSame(6, $profile['sample_player']);
        $this->assertSame(80.0, $profile['means']['Yardas de recepción']);
        $over = $model->playerEstimate($quote, $profile);
        $under = $model->playerEstimate([...$quote, 'selection' => 'under'], $profile);
        $this->assertTrue($over['calibrated']);
        $this->assertTrue($over['conditional_on_playing']);
        $this->assertEqualsWithDelta(1, $over['win_probability'] + $under['win_probability'], 0.00002);
        $data['injuries']['home'] = [['name' => "Ja'Marr Chase", 'status' => 'Out']];
        $injured = $model->playerProjections($game, $data, 'CIN', 'BAL', now()->timestamp)['jamarrchase'];
        $this->assertFalse($injured['available']);
        $this->assertNull($model->playerEstimate($quote, $injured));
    }

    public function test_calibrated_market_probabilities_are_complementary_and_push_is_preserved(): void
    {
        $calibration = app(ProbabilityCalibration::class)->fit(array_fill(0, 100, ['probability' => 0.8, 'outcome' => 0]));
        $this->assertLessThan(0.8, app(ProbabilityCalibration::class)->apply(0.8, $calibration));
        $baseline = ['version' => NflAdvancedModel::VERSION, 'home_mean' => 24, 'away_mean' => 20, 'margin_deviation' => 13, 'total_deviation' => 14, 'sample_home' => 20, 'sample_away' => 20, 'calibrators' => ['total' => $calibration]];
        $service = app(MarketEstimateService::class);
        $over = $service->estimate(['market' => 'total', 'selection' => 'over', 'line' => 44, 'odds' => 2], $baseline);
        $under = $service->estimate(['market' => 'total', 'selection' => 'under', 'line' => 44, 'odds' => 2], $baseline);
        $this->assertTrue($over['calibrated']);
        $this->assertGreaterThan(0, $over['push_probability']);
        $this->assertEqualsWithDelta(1, $over['win_probability'] + $under['win_probability'] + $over['push_probability'], 0.00002);
    }

    private function game(): NflGame
    {
        return NflGame::factory()->create([
            'season' => 2026, 'stage' => 'Regular Season', 'kickoff_at' => now()->addHours(12),
            'venue' => 'Paycor Stadium',
            'home_team_id' => NflTeam::factory()->create(['name' => 'Cincinnati Bengals'])->id,
            'away_team_id' => NflTeam::factory()->create(['name' => 'Baltimore Ravens'])->id,
        ]);
    }

    private function seedHistory(): void
    {
        $rows = [];
        $teams = ['CIN', 'BAL', 'BUF', 'KC'];
        for ($i = 0; $i < 260; $i++) {
            $season = $i < 130 ? 2024 : 2025;
            $date = CarbonImmutable::parse($season.'-09-01', 'UTC')->addDays($i % 130);
            $home = $teams[$i % 4];
            $away = $teams[($i + 1 + intdiv($i, 4) % 2) % 4];
            $rows[] = $this->row('test-'.$i, $season, $date->toDateTimeString(), $home, $away, 18 + $i % 17, 14 + $i % 13);
        }
        DB::table('nfl_model_games')->insert($rows);
    }

    private function row(string $id, int $season, string $date, string $home, string $away, int $homePoints, int $awayPoints): array
    {
        return [
            'game_id' => $id, 'season' => $season, 'kickoff_at' => $date, 'home_team' => $home, 'away_team' => $away,
            'home_points' => $homePoints, 'away_points' => $awayPoints, 'neutral_site' => false,
            'home_stats' => json_encode(['passing_yards' => 180 + $homePoints, 'rushing_yards' => 90 + $homePoints, 'touchdowns' => 3, 'epa_per_play' => 0.12]),
            'away_stats' => json_encode(['passing_yards' => 170 + $awayPoints, 'rushing_yards' => 100 + $awayPoints, 'touchdowns' => 2, 'epa_per_play' => -0.03]),
            'roof' => 'outdoors', 'temperature_c' => 12, 'wind_kmh' => 15, 'spread_line' => 3, 'total_line' => 44, 'imported_at' => now()->toDateTimeString(),
        ];
    }
}
