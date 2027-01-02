<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Services\PostMatchReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PostMatchReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_nfl_review_preserves_original_analysis_and_compares_archived_score_and_every_parlay_leg(): void
    {
        $kickoff = now()->toImmutable()->subHours(5);
        $score = ['home' => ['total' => 24], 'away' => ['total' => 21]];
        $game = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => $kickoff, 'finalized_at' => now(), 'scores' => $score,
            'detail' => ['game_stats' => [['label' => 'Yardas totales', 'home' => 999, 'away' => 0]]],
            'final_snapshot' => ['confirmed_at' => now()->toIso8601String(), 'game' => ['scores' => $score], 'detail' => [
                'game_stats' => [['label' => 'Yardas totales', 'home' => 300, 'away' => 340], ['label' => 'Yardas aéreas', 'home' => 200, 'away' => 230], ['label' => 'Pérdidas de balón', 'home' => 0, 'away' => 2]],
                'player_stats' => [['name' => 'Jugador A', 'stats' => ['rushing' => ['yards' => 89]]]],
            ]]]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $kickoff->subHour(), 'input_snapshot' => [
            'match' => ['kickoff_at' => $kickoff->toIso8601String()], 'sports_data' => ['point_model' => ['version' => 'test-model', 'as_of' => $kickoff->subHour()->toIso8601String(),
                'home' => ['points' => 22, 'passing_yards' => 220], 'away' => ['points' => 25, 'passing_yards' => 210]]],
        ], 'content' => ['headline' => 'Pronóstico previo', 'factors' => ['Producción ofensiva local']]]);
        $original = $analysis->input_snapshot;
        $winner = GamePick::factory()->for($analysis)->create(['result' => 'won', 'legs' => [['market' => 'moneyline', 'selection' => 'home', 'estimate' => ['conditional_win_probability' => 0.75, 'version' => 'test-model']]]]);
        $push = GamePick::factory()->for($analysis)->create(['market' => 'total', 'selection' => 'over', 'line' => 45, 'result' => 'push']);
        $parlay = GamePick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'result' => 'lost', 'legs' => [
            ['market' => 'spread', 'selection' => 'home', 'line' => -2.5],
            ['market' => 'Yardas terrestres', 'selection' => 'over', 'line' => 90.5, 'player_name' => 'Jugador A'],
        ]]);
        $retrospective = GameAnalysis::factory()->for($game)->create(['generated_at' => now(), 'content' => ['mode' => 'retrospective']]);
        GamePick::factory()->for($retrospective)->create(['result' => 'won']);
        Http::preventStrayRequests();
        $service = app(PostMatchReviewService::class);
        $this->assertTrue($service->refresh($game));
        $review = $game->refresh()->post_match_review;
        $this->assertSame('pregame', $review['mode']);
        $this->assertSame($analysis->id, $review['forecast']['analysis_id']);
        $this->assertSame(['won' => 1, 'lost' => 1, 'push' => 1, 'void' => 0, 'unresolved' => 0], $review['counts']);
        $this->assertSame(45, $review['score']['total']);
        $this->assertSame(300, $review['statistics'][0]['home']);
        $this->assertSame('contrast', $review['observations'][0]['relation']);
        $this->assertSame('aligned', $review['observations'][1]['relation']);
        $this->assertEquals(2, $review['metrics'][0]['difference']);
        $this->assertSame('won', $review['picks'][2]['legs'][0]['result']);
        $this->assertSame('lost', $review['picks'][2]['legs'][1]['result']);
        $this->assertEquals(89, $review['picks'][2]['legs'][1]['observed']);
        $this->assertEquals(0.5, $review['picks'][2]['legs'][0]['line_difference']);
        $this->assertEquals(-1.5, $review['picks'][2]['legs'][1]['line_difference']);
        $this->assertSame(1, $review['learning']['calibration_count']);
        $this->assertSame(0.0625, $review['learning']['mean_brier']);
        $this->assertSame($original, $analysis->refresh()->input_snapshot);
        $this->assertSame('won', $winner->refresh()->result);
        $this->assertSame('push', $push->refresh()->result);
        $this->assertSame('lost', $parlay->refresh()->result);
        $reviewedAt = $game->post_match_reviewed_at;
        $this->travel(1)->minutes();
        $this->assertFalse($service->refresh($game));
        $this->assertTrue($game->refresh()->post_match_reviewed_at->eq($reviewedAt));
        $this->get(route('public.detalle', $game))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('postMatchReview.mode', 'pregame')->where('postMatchReview.forecast.analysis_id', $analysis->id)->where('postMatchReview.score.home', 24)->where('analysis.id', $retrospective->id));
    }

    public function test_football_reconstruction_compares_goals_corners_player_shots_and_parlay_without_training_leakage(): void
    {
        $kickoff = now()->toImmutable()->subHours(4);
        $fixture = FootballFixture::factory()->create(['status' => 'FT', 'kickoff_at' => $kickoff, 'finalized_at' => now(), 'scores' => ['home' => ['total' => 1], 'away' => ['total' => 2]]]);
        $home = $fixture->homeTeam->external_id;
        $away = $fixture->awayTeam->external_id;
        $fixture->update(['final_snapshot' => ['confirmed_at' => now()->toIso8601String(), 'fixture' => [
            'teams' => ['home' => ['id' => $home], 'away' => ['id' => $away]], 'score' => ['fulltime' => ['home' => 1, 'away' => 2]],
            'statistics' => [
                ['team' => ['id' => $home], 'statistics' => [['type' => 'Corner Kicks', 'value' => 6], ['type' => 'Total Shots', 'value' => 12]]],
                ['team' => ['id' => $away], 'statistics' => [['type' => 'Corner Kicks', 'value' => 4], ['type' => 'Total Shots', 'value' => 10]]],
            ], 'players' => [['team' => ['id' => $home], 'players' => [['player' => ['id' => 123, 'name' => 'Jugador B'], 'statistics' => [['games' => ['minutes' => 80], 'shots' => ['total' => 3, 'on' => 2]]]]]]],
        ], 'detail' => ['game_stats' => [['label' => 'Tiros totales', 'home' => 12, 'away' => 10]]]]]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now(), 'input_snapshot' => ['mode' => 'retrospective', 'kickoff_at' => $kickoff->toIso8601String(), 'goal_model' => ['version' => 'poisson', 'as_of' => $kickoff->toIso8601String(), 'expected_home_goals' => 1.5, 'expected_away_goals' => 1.2]]]);
        FootballPick::factory()->for($analysis)->create(['market' => 'player_shots', 'selection' => 'over', 'line' => 2.5, 'result' => 'won', 'legs' => [['market' => 'player_shots', 'selection' => 'over', 'line' => 2.5, 'player_name' => 'Jugador B', 'player_id' => 123, 'estimate' => ['conditional_win_probability' => 0.6, 'version' => 'test']]]]);
        FootballPick::factory()->for($analysis)->create(['market' => 'corners_total', 'selection' => 'over', 'line' => 10, 'result' => 'push']);
        FootballPick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'result' => 'lost', 'legs' => [
            ['market' => 'result_1x2', 'selection' => 'home'], ['market' => 'team_shots', 'team_side' => 'home', 'selection' => 'over', 'line' => 9.5],
        ]]);
        Http::preventStrayRequests();
        $this->artisan('pixelstats:post-match-review', ['--league' => 'football'])->assertSuccessful();
        $review = $fixture->refresh()->post_match_review;
        $this->assertSame('retrospective', $review['mode']);
        $this->assertSame(1, $review['counts']['won']);
        $this->assertEquals(3, $review['picks'][0]['legs'][0]['observed']);
        $this->assertEquals(10, $review['picks'][1]['legs'][0]['observed']);
        $this->assertSame('lost', $review['picks'][2]['legs'][0]['result']);
        $this->assertEquals(12, $review['picks'][2]['legs'][1]['observed']);
        $this->assertEquals(-0.5, $review['metrics'][0]['difference']);
        $this->assertFalse($review['learning']['eligible']);
        $this->assertSame(0, $review['learning']['calibration_count']);
        $this->assertNull($review['picks'][0]['brier']);
        $this->get(route('football.show', $fixture))->assertOk()->assertInertia(fn (Assert $page) => $page->where('postMatchReview.mode', 'retrospective')->where('postMatchReview.score.away', 2));
    }

    public function test_review_skips_unfinished_and_cancelled_games_and_updates_when_a_forecast_is_recovered(): void
    {
        $score = ['home' => ['total' => 7], 'away' => ['total' => 0]];
        $attributes = ['kickoff_at' => now()->subDay(), 'scores' => $score, 'finalized_at' => now(), 'final_snapshot' => ['game' => ['scores' => $score], 'detail' => []]];
        $archived = NflGame::factory()->create([...$attributes, 'status' => 'FT']);
        $live = NflGame::factory()->create([...$attributes, 'status' => 'Q4', 'finalized_at' => null]);
        $cancelled = NflGame::factory()->create([...$attributes, 'status' => 'CANC']);
        $incomplete = NflGame::factory()->create([...$attributes, 'status' => 'FT', 'final_snapshot' => ['detail' => []]]);
        Http::preventStrayRequests();
        $this->artisan('pixelstats:post-match-review')->assertSuccessful();
        $this->assertSame('none', $archived->refresh()->post_match_review['mode']);
        $this->assertNull($live->refresh()->post_match_review);
        $this->assertNull($cancelled->refresh()->post_match_review);
        $this->assertNull($incomplete->refresh()->post_match_review);
        $analysis = GameAnalysis::factory()->for($archived)->create(['generated_at' => now()]);
        $pick = GamePick::factory()->for($analysis)->create(['result' => 'pending']);
        $this->artisan('pixelstats:post-match-review', ['--recent' => true])->assertSuccessful();
        $this->assertSame('retrospective', $archived->refresh()->post_match_review['mode']);
        $this->assertSame(1, $archived->post_match_review['counts']['unresolved']);
        $pick->update(['result' => 'won']);
        $this->assertTrue(app(PostMatchReviewService::class)->refresh($archived));
        $this->assertSame(1, $archived->refresh()->post_match_review['counts']['won']);
    }
}
