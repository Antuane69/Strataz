<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use App\Services\FootballGoalModel;
use App\Services\NflAdvancedModel;
use App\Services\OddsHistoryService;
use App\Services\ParlayEvaluationService;
use App\Services\PortfolioBetSettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ParlayBuilderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-31 16:00:00', 'UTC'));
        Http::preventStrayRequests();
    }

    private function quote(string $market, string $selection, ?float $line = null, array $extras = []): array
    {
        return ['market' => $market, 'selection' => $selection, 'line' => $line, 'odds' => 1.9, 'bookmaker' => 'Casa A', 'observed_at' => now()->subHour()->toIso8601String(), ...$extras];
    }

    private function reference(NflGame|FootballFixture $match, array $quote): array
    {
        return ['league' => $match instanceof NflGame ? 'nfl' : 'football', 'match_id' => $match->id, 'selection_id' => OddsHistoryService::selectionKey($quote)];
    }

    private function football(array $quotes): FootballFixture
    {
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->addHours(5), 'detail_updated_at' => now(), 'detail' => ['odds' => ['markets' => $quotes]]]);
        $model = ['version' => FootballGoalModel::VERSION, 'as_of' => now()->subMinutes(30)->toIso8601String(), 'latest_result_at' => now()->subDay()->toIso8601String(),
            'sample_league' => 400, 'sample_home' => 15, 'sample_away' => 15, 'expected_home_goals' => 1.7, 'expected_away_goals' => 1.0, 'probabilities' => app(FootballGoalModel::class)->probabilities(1.7, 1.0)];
        FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now()->subMinutes(25), 'input_snapshot' => ['kickoff_at' => $fixture->kickoff_at->toIso8601String(), 'goal_model' => $model]]);

        return $fixture;
    }

    private function nfl(array $quotes): NflGame
    {
        return NflGame::factory()->create(['kickoff_at' => now()->addHours(3), 'detail_updated_at' => now(), 'detail' => ['odds' => ['markets' => $quotes, 'player' => []],
            'point_model' => ['version' => NflAdvancedModel::VERSION, 'as_of' => now()->subHour()->toIso8601String(), 'latest_result_at' => now()->subDay()->toIso8601String(), 'home_mean' => 24, 'away_mean' => 20]]]);
    }

    public function test_catalog_and_poisson_combinations_use_only_saved_data_and_expose_redundancy_conflicts_and_missing_joint_model(): void
    {
        $both = $this->quote('both_score', 'yes');
        $over = $this->quote('goals_total', 'over', 1.5);
        $under = $this->quote('goals_total', 'under', 1.5);
        $corners = $this->quote('corners_total', 'over', 8.5);
        $integer = $this->quote('goals_total', 'over', 2);
        $fixture = $this->football([$both, $over, $under, $corners, $integer]);
        $other = FootballFixture::factory()->create(['league_id' => 40, 'kickoff_at' => now()->addHour()]);
        $this->get(route('parlays.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('public/parlays/page')->has('matches', 1));
        $this->getJson(route('parlays.markets', ['league' => 'football', 'match' => $fixture->id]))->assertOk()->assertJsonCount(5, 'quotes');
        $this->getJson(route('parlays.markets', ['league' => 'football', 'match' => $other->id]))->assertNotFound();
        $params = ['legs' => [$this->reference($fixture, $both), $this->reference($fixture, $over)], 'odds' => '2.50'];
        $result = $this->getJson(route('parlays.evaluate', $params))->assertOk()->assertJsonPath('compatible', true)->assertJsonPath('method', 'football_poisson')->json();
        $probability = (1 - exp(-1.7)) * (1 - exp(-1.0));
        $this->assertEqualsWithDelta($probability, $result['distribution']['win'], 1e-7);
        $this->assertGreaterThan(0, $result['groups'][0]['dependency']['difference']);
        $this->assertEqualsWithDelta(2.5 * $probability - 1, $result['expected_return'], 1e-7);
        $this->assertTrue(collect($result['issues'])->contains(fn ($issue) => str_contains($issue['message'], 'redundante')));
        $integerResult = $this->getJson(route('parlays.evaluate', ['legs' => [$this->reference($fixture, $integer)], 'odds' => '2.50']))->assertOk()->json();
        $this->assertEqualsWithDelta(exp(-2.7) * 2.7 ** 2 / 2, $integerResult['distribution']['refund'], 1e-7);
        $this->getJson(route('parlays.evaluate', ['legs' => [$this->reference($fixture, $both), $this->reference($fixture, $under)]]))->assertOk()->assertJsonPath('compatible', false)->assertJsonPath('distribution', null);
        $this->getJson(route('parlays.evaluate', ['legs' => [$this->reference($fixture, $both), $this->reference($fixture, $corners)]]))->assertOk()->assertJsonPath('compatible', true)->assertJsonPath('distribution', null);
        $this->getJson(route('parlays.evaluate', ['legs' => [['league' => 'football', 'match_id' => $fixture->id, 'selection_id' => str_repeat('a', 64)]]]))->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_nfl_uses_paired_residuals_and_distinct_matches_can_combine_with_explicit_independence(): void
    {
        $estimate = ['version' => NflAdvancedModel::VERSION, 'win_probability' => 0.6, 'push_probability' => 0.1, 'sample_home' => 20, 'sample_away' => 20];
        $home = $this->quote('moneyline', 'home', extras: ['estimate' => $estimate]);
        $total = $this->quote('total', 'over', 42.5, ['estimate' => [...$estimate, 'win_probability' => 0.7, 'push_probability' => 0.0]]);
        $game = $this->nfl([$home, $total]);
        $pairs = [...array_fill(0, 50, ['home' => 3, 'away' => -3]), ...array_fill(0, 25, ['home' => -8, 'away' => 2]), ...array_fill(0, 25, ['home' => -2, 'away' => 2])];
        $this->mock(NflAdvancedModel::class, fn ($mock) => $mock->shouldReceive('validationResidualPairs')->once()->andReturn($pairs));
        $service = app(ParlayEvaluationService::class);
        $review = $service->evaluate([$this->reference($game, $home), $this->reference($game, $total)], 2.2);
        $this->assertSame('nfl_residuals', $review['method']);
        $this->assertSame(100, $review['groups'][0]['sample']);
        $this->assertEqualsWithDelta(0.5, $review['distribution']['win'], 1e-9);
        $this->assertEqualsWithDelta(0.25, $review['distribution']['loss'], 1e-9);
        $this->assertEqualsWithDelta(0.25, $review['distribution']['partial'], 1e-9);
        $this->assertNull($review['expected_return']);
        $this->assertEqualsWithDelta(0.35, $review['return_range']['min'], 1e-9);
        $this->assertEqualsWithDelta(0.65, $review['return_range']['max'], 1e-9);
        $both = $this->quote('both_score', 'yes');
        $fixture = $this->football([$both]);
        $cross = $service->evaluate([$this->reference($game, $home), $this->reference($fixture, $both)], 3);
        $this->assertSame('independent_matches', $cross['method']);
        $this->assertEqualsWithDelta(0.6 * (1 - exp(-1.7)) * (1 - exp(-1)), $cross['distribution']['win'], 1e-7);
        $this->assertNull($cross['expected_return']);
        $single = $service->evaluate([$this->reference($game, $home)], 2);
        $this->assertEqualsWithDelta(0.3, $single['expected_return'], 1e-9);
        $this->assertEqualsWithDelta(1.5, $single['fair_odds'], 1e-9);
        Http::assertNothingSent();
    }

    public function test_custom_parlays_are_saved_idempotently_and_automatically_track_all_matches(): void
    {
        $user = User::factory()->create();
        $home = $this->quote('moneyline', 'home');
        $away = $this->quote('moneyline', 'away');
        $total = $this->quote('total', 'over', 47);
        $game = $this->nfl([$home, $away, $total]);
        $winner = $this->quote('result_1x2', 'home');
        $fixture = $this->football([$winner]);
        $base = ['client_id' => Str::uuid()->toString(), 'legs' => [$this->reference($game, $home), $this->reference($fixture, $winner)], 'odds' => '3.50', 'stake' => '100.00', 'placed_bookmaker' => 'Casa real'];
        $this->post(route('parlays.store'), $base)->assertRedirect(route('login'));
        $this->actingAs($user)->post(route('parlays.store'), $base)->assertRedirect()->assertSessionHasNoErrors();
        $first = PersonalBet::firstOrFail();
        $this->assertSame('mixed', $first->sport);
        $this->assertSame('parlay', $first->type);
        $this->assertSame('3.50', $first->odds);
        $this->assertCount(2, $first->custom_parlay_snapshot['legs']);
        $this->assertDatabaseCount('personal_bet_parlay_matches', 2);
        $this->post(route('parlays.store'), $base)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('personal_bets', 1);
        $this->post(route('parlays.store'), [...$base, 'legs' => [$this->reference($game, $away)]])->assertSessionHasErrors('client_id');
        $lostData = [...$base, 'client_id' => Str::uuid()->toString(), 'legs' => [$this->reference($game, $away), $this->reference($fixture, $winner)]];
        $this->post(route('parlays.store'), $lostData)->assertRedirect()->assertSessionHasNoErrors();
        $lost = PersonalBet::where('client_id', $lostData['client_id'])->firstOrFail();
        $mixedData = [...$base, 'client_id' => Str::uuid()->toString(), 'legs' => [$this->reference($game, $home), $this->reference($game, $total)]];
        $this->post(route('parlays.store'), $mixedData)->assertRedirect()->assertSessionHasNoErrors();
        $mixed = PersonalBet::where('client_id', $mixedData['client_id'])->firstOrFail();
        $this->assertSame('american_football', $mixed->sport);
        $this->assertDatabaseCount('personal_bet_parlay_matches', 5);
        $this->travelTo($game->kickoff_at->addHours(4));
        $score = ['home' => ['total' => 27], 'away' => ['total' => 20]];
        $game->update(['status' => 'FT', 'scores' => $score, 'finalized_at' => now(), 'final_snapshot' => ['game' => ['scores' => $score], 'detail' => []]]);
        $settlements = app(PortfolioBetSettlementService::class);
        $this->assertSame(1, $settlements->settleGame($game));
        $this->assertSame('pending', $first->refresh()->status);
        $this->assertSame('won', $first->custom_parlay_results['legs'][0]['result']);
        $this->assertSame('pending', $first->custom_parlay_results['legs'][1]['result']);
        $this->assertSame('lost', $lost->refresh()->status);
        $this->assertSame(0, $lost->return_cents);
        $this->assertSame('pending', $mixed->refresh()->status);
        $this->assertSame('mixed_refund', $mixed->custom_parlay_results['resolution']);
        $fixture->update(['status' => 'FT', 'finalized_at' => now(), 'final_snapshot' => ['fixture' => ['score' => ['fulltime' => ['home' => 2, 'away' => 1]]]]]);
        $this->assertSame(1, $settlements->settlePending());
        $this->assertSame('won', $first->refresh()->status);
        $this->assertSame(35000, $first->return_cents);
        $this->assertSame('won', $lost->refresh()->custom_parlay_results['legs'][1]['result']);
        $this->assertTrue($lost->custom_parlay_results['complete']);
        $this->assertSame(0, $settlements->settlePending());
        $this->assertNotNull($first->automatic_settled_at);
        $this->post(route('parlays.store'), $base)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('personal_bets', 3);
        $this->get(route('portfolio.index', ['month' => $first->bet_date->format('Y-m')]))->assertOk()->assertInertia(fn (Assert $page) => $page->has('bets', 3));
        Http::assertNothingSent();
    }

    public function test_latest_saved_capture_refreshes_reference_price_and_single_picks_keep_clv_and_automatic_settlement(): void
    {
        $estimate = ['version' => NflAdvancedModel::VERSION, 'win_probability' => 0.6, 'push_probability' => 0, 'sample_home' => 20, 'sample_away' => 20];
        $home = $this->quote('moneyline', 'home', extras: ['estimate' => $estimate]);
        $total = $this->quote('total', 'over', 47);
        $game = $this->nfl([$home, $total]);
        $new = [...$home, 'odds' => 2.2, 'observed_at' => now()->subMinutes(10)->toIso8601String()];
        $history = app(OddsHistoryService::class);
        $history->record($game, [$new], now()->toIso8601String());
        $this->getJson(route('parlays.markets', ['league' => 'nfl', 'match' => $game->id]))->assertOk()->assertJsonCount(1, 'quotes')
            ->assertJsonPath('quotes.0.odds', 2.2)->assertJsonPath('quotes.0.estimate.win_probability', 0.6);
        $this->getJson(route('parlays.evaluate', ['legs' => [$this->reference($game, $total)]]))->assertUnprocessable();
        $user = User::factory()->create();
        $this->actingAs($user)->post(route('parlays.store'), ['client_id' => Str::uuid()->toString(), 'legs' => [$this->reference($game, $home)], 'stake' => '100', 'odds' => '2.10', 'placed_bookmaker' => 'Casa A'])->assertRedirect()->assertSessionHasNoErrors();
        $bet = PersonalBet::firstOrFail();
        $this->assertSame('individual', $bet->type);
        $this->assertSame(2.2, $bet->custom_parlay_snapshot['legs'][0]['odds']);
        $this->travelTo($game->kickoff_at->subMinutes(15));
        $history->record($game, [[...$home, 'odds' => 1.8, 'observed_at' => now()->toIso8601String()]], now()->toIso8601String());
        $this->travelTo($game->kickoff_at->addHours(4));
        $score = ['home' => ['total' => 27], 'away' => ['total' => 20]];
        $game->update(['status' => 'FT', 'finalized_at' => now(), 'final_snapshot' => ['game' => ['scores' => $score], 'detail' => []]]);
        $this->assertSame(1, app(PortfolioBetSettlementService::class)->settlePending());
        $this->assertSame('won', $bet->refresh()->status);
        $this->assertSame(21000, $bet->return_cents);
        $this->assertEqualsWithDelta(16.67, app(OddsHistoryService::class)->personalComparison($bet)['clv'], 0.01);
        Http::assertNothingSent();
    }
}
