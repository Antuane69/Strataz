<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\FootballTeam;
use App\Services\FootballGoalModel;
use App\Services\FootballSettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FootballGoalModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_poisson_probabilities_are_complementary_and_use_the_goal_distribution(): void
    {
        $model = app(FootballGoalModel::class);
        $probabilities = $model->probabilities(1.0, 1.0);
        $this->assertEqualsWithDelta(1, array_sum($probabilities['result_1x2']), 1e-10);
        $this->assertEqualsWithDelta($probabilities['result_1x2']['home'], $probabilities['result_1x2']['away'], 1e-10);
        $this->assertEqualsWithDelta((1 - exp(-1)) ** 2, $probabilities['both_score']['yes'], 1e-10);
        $this->assertEqualsWithDelta(5 * exp(-2), $probabilities['goals_total']['2.5']['under'], 1e-10);
        foreach ($probabilities['goals_total'] as $line) {
            $this->assertEqualsWithDelta(1, array_sum($line), 1e-10);
        }
        $this->assertGreaterThan($probabilities['goals_total']['3.5']['over'], $probabilities['goals_total']['1.5']['over']);
        $this->assertEqualsWithDelta(1, array_sum($probabilities['both_score']), 1e-10);
    }

    public function test_model_uses_only_available_prior_results_and_shrinks_missing_teams_to_league_means(): void
    {
        $cutoff = CarbonImmutable::parse('2026-12-29 19:00 UTC');
        $model = app(FootballGoalModel::class);
        $this->assertNull($model->estimate([], 10, 20, $cutoff->timestamp, 10));
        $history = [];
        foreach (range(1, 120) as $id) {
            $kickoff = $cutoff->subDays($id + 1);
            $history[] = [
                'id' => $id, 'season' => 2026, 'home' => $id <= 20 ? 10 : 30,
                'away' => $id <= 20 ? 20 : 40, 'kickoff' => $kickoff->timestamp,
                'available' => $kickoff->addHours(3)->timestamp, 'home_goals' => $id <= 20 ? 4 : 1, 'away_goals' => 1,
            ];
        }
        $prediction = $model->estimate($history, 10, 20, $cutoff->timestamp, 10);
        $this->assertSame(120, $prediction['sample_league']);
        $this->assertSame(20, $prediction['sample_home']);
        $this->assertGreaterThan($prediction['league_home_goals'], $prediction['expected_home_goals']);
        $history[] = [...$history[0], 'id' => 1000, 'kickoff' => $cutoff->subHour()->timestamp, 'available' => $cutoff->addHour()->timestamp, 'home_goals' => 30];
        $history[] = [...$history[0], 'id' => 1001, 'kickoff' => $cutoff->addDay()->timestamp, 'available' => $cutoff->addDays(2)->timestamp, 'home_goals' => 30];
        $this->assertSame($prediction, $model->estimate($history, 10, 20, $cutoff->timestamp, 10));
        $unseen = $model->estimate($history, 70, 80, $cutoff->timestamp, 10);
        $this->assertSame(0, $unseen['sample_home']);
        $this->assertSame(0, $unseen['sample_away']);
        $this->assertEqualsWithDelta($unseen['league_home_goals'], $unseen['expected_home_goals'], 1e-10);
        $this->assertEqualsWithDelta($unseen['league_away_goals'], $unseen['expected_away_goals'], 1e-10);
        $estimate = $model->quoteEstimate(['market' => 'goals_total', 'selection' => 'over', 'line' => 2.5, 'odds' => 2.1], $prediction);
        $this->assertEqualsWithDelta($prediction['probabilities']['goals_total']['2.5']['over'], $estimate['win_probability'], 1e-10);
        $this->assertEqualsWithDelta($estimate['win_probability'] * 2.1 - 1, $estimate['expected_return'], 1e-10);
        $this->assertNull($model->quoteEstimate(['market' => 'goals_total', 'selection' => 'over', 'line' => 2, 'odds' => 2.1], $prediction));
    }

    public function test_historical_import_is_idempotent_and_does_not_create_public_fixtures(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00 UTC'));
        config(['pixelstats.football.key' => 'football-test']);
        Http::preventStrayRequests();
        $rows = [];
        foreach (range(1, 380) as $id) {
            $rows[] = [
                'league' => ['id' => 39, 'season' => 2024],
                'fixture' => ['id' => $id, 'timestamp' => now()->subYears(2)->addDays($id % 150)->timestamp, 'status' => ['short' => 'FT']],
                'teams' => ['home' => ['id' => 10], 'away' => ['id' => 20]],
                'score' => ['fulltime' => ['home' => 2, 'away' => 1]],
            ];
        }
        $rows[] = [...$rows[0], 'league' => ['id' => 2, 'season' => 2024]];
        Http::fake(['v3.football.api-sports.io/fixtures*' => Http::response(['errors' => [], 'response' => $rows])]);
        $this->artisan('pixelstats:football-history', ['seasons' => ['2024']])->assertSuccessful();
        $this->artisan('pixelstats:football-history', ['seasons' => ['2024']])->assertSuccessful();
        $this->assertDatabaseCount('football_goal_results', 380);
        $this->assertDatabaseCount('football_fixtures', 0);
        $this->assertDatabaseCount('nfl_games', 0);
        Http::assertSentCount(1);
    }

    public function test_only_confirmed_archives_join_local_training_history_without_duplicates(): void
    {
        $home = FootballTeam::factory()->create(['external_id' => 10]);
        $away = FootballTeam::factory()->create(['external_id' => 20]);
        $kickoff = now('UTC')->subDays(2);
        $fixture = FootballFixture::factory()->for($home, 'homeTeam')->for($away, 'awayTeam')->create([
            'external_id' => 123, 'status' => 'FT', 'kickoff_at' => $kickoff, 'finalized_at' => $kickoff->copy()->addHours(2),
            'scores' => ['home' => ['total' => 3], 'away' => ['total' => 1]],
            'final_snapshot' => ['fixture' => ['fixture' => ['status' => ['short' => 'FT']], 'score' => ['fulltime' => ['home' => 3, 'away' => 1]]]],
        ]);
        DB::table('football_goal_results')->insert([
            'external_id' => 123, 'season' => $fixture->season, 'home_team_external_id' => 10,
            'away_team_external_id' => 20, 'kickoff_at' => $kickoff, 'home_goals' => 2, 'away_goals' => 1, 'imported_at' => now(),
        ]);
        FootballFixture::factory()->create(['status' => 'FT', 'finalized_at' => null, 'kickoff_at' => $kickoff]);
        $history = app(FootballGoalModel::class)->history();
        $this->assertCount(1, $history);
        $this->assertSame(3, $history[0]['home_goals']);
        $this->assertSame($fixture->finalized_at->timestamp, $history[0]['available']);
    }

    public function test_brier_counts_only_genuine_pregame_individual_poisson_estimates(): void
    {
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->subDays(2)]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $retro = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->addHour()]);
        foreach (range(1, 20) as $id) {
            FootballPick::factory()->for($analysis)->create([
                'fingerprint' => hash('sha256', (string) $id), 'result' => 'won', 'type' => 'individual',
                'legs' => [['estimate' => ['version' => FootballGoalModel::VERSION, 'conditional_win_probability' => 0.6]]],
            ]);
        }
        FootballPick::factory()->for($retro)->create([
            'result' => 'won', 'legs' => [['estimate' => ['version' => FootballGoalModel::VERSION, 'conditional_win_probability' => 0.1]]],
        ]);
        $summary = app(FootballSettlementService::class)->summary()['all'];
        $this->assertSame(21, $summary['total']);
        $this->assertSame(21, $summary['won']);
        $this->assertSame(1, $summary['retrospective']);
        $this->assertSame(20, $summary['calibration_count']);
        $this->assertEqualsWithDelta(0.16, $summary['brier'], 1e-10);
    }

    public function test_backtest_rejects_insufficient_history(): void
    {
        $this->artisan('pixelstats:football-backtest')->assertFailed();
    }
}
