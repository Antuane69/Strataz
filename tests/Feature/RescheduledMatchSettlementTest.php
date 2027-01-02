<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Models\User;
use App\Services\FootballSettlementService;
use App\Services\PickPerformanceService;
use App\Services\PickSettlementService;
use App\Services\PortfolioBetSettlementService;
use App\Services\PortfolioRecommendationService;
use App\Services\PostMatchReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RescheduledMatchSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        Http::preventStrayRequests();
    }

    public function test_nfl_reopens_legacy_automatic_settlements_and_evaluates_new_schedule_separately(): void
    {
        $original = now()->subDays(2)->toImmutable();
        $kickoff = now()->subDay()->toImmutable();
        $scores = ['home' => ['total' => 27], 'away' => ['total' => 20]];
        $game = NflGame::factory()->create([
            'status' => 'FT', 'kickoff_at' => $original, 'finalized_at' => now(), 'scores' => $scores,
            'final_snapshot' => ['game' => ['scores' => $scores], 'detail' => []],
        ]);
        $old = GameAnalysis::factory()->for($game)->create(['generated_at' => $original->subHour()]);
        $oldPick = GamePick::factory()->for($old)->create();
        $oldSnapshot = app(PortfolioRecommendationService::class)->resolve('nfl', $oldPick->id);
        $user = User::factory()->create();
        $automatic = PersonalBet::factory()->for($user)->create(['nfl_pick_id' => $oldPick->id, 'recommendation_snapshot' => $oldSnapshot]);
        $manual = PersonalBet::factory()->for($user)->won()->create(['nfl_pick_id' => $oldPick->id, 'recommendation_snapshot' => $oldSnapshot, 'return_cents' => 6500]);
        app(PickSettlementService::class)->settle($game, includeRetrospective: true);
        $this->assertSame('won', $automatic->refresh()->status);

        // Simulate an archived record created before schedule validation was introduced.
        $game->update(['kickoff_at' => $kickoff]);
        $new = GameAnalysis::factory()->for($game)->create(['generated_at' => $kickoff->subHour()]);
        $newPick = GamePick::factory()->for($new)->create();
        $newSnapshot = app(PortfolioRecommendationService::class)->resolve('nfl', $newPick->id);
        $afterReschedule = PersonalBet::factory()->for($user)->create(['nfl_pick_id' => $oldPick->id, 'recommendation_snapshot' => [...$oldSnapshot, 'kickoff_at' => $kickoff->toIso8601String()]]);
        $newBet = PersonalBet::factory()->for($user)->create(['nfl_pick_id' => $newPick->id, 'recommendation_snapshot' => $newSnapshot]);
        $recordedEarlier = PersonalBet::factory()->for($user)->won()->create(['nfl_pick_id' => $newPick->id, 'recommendation_snapshot' => [...$newSnapshot, 'kickoff_at' => $original->toIso8601String()], 'automatic_settled_at' => now(), 'automatic_result' => 'won']);

        $this->artisan('pixelstats:review-match-schedules')->assertSuccessful();
        $this->assertSame('unresolved', $oldPick->refresh()->result);
        $this->assertNull($oldPick->settled_at);
        $this->assertSame('pending', $automatic->refresh()->status);
        $this->assertNull($automatic->return_cents);
        $this->assertNull($automatic->automatic_settled_at);
        $this->assertSame('pending', $afterReschedule->refresh()->status);
        $this->assertSame('pending', $recordedEarlier->refresh()->status);
        $this->assertNull($recordedEarlier->automatic_settled_at);
        $this->assertSame('won', $newPick->refresh()->result);
        $this->assertSame('won', $newBet->refresh()->status);
        $this->assertSame(6500, $manual->refresh()->return_cents);

        $stats = app(PickPerformanceService::class)->summary('nfl')['all'];
        $this->assertSame(2, $stats['total']);
        $this->assertSame(1, $stats['won']);
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(0.85, $stats['profit']);
        $this->actingAs($user)->get(route('portfolio.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('monthly.won', 2)->where('monthly.pending_count', 3)->where('monthly.net_cents', 6500)
            ->where('bets.0.id', $recordedEarlier->id)->where('bets.0.settlement_reason', 'El inicio cambió después del registro; confirma las reglas de la casa.'));
        $this->artisan('pixelstats:review-match-schedules')->assertSuccessful();
        $this->assertSame('pending', $automatic->refresh()->status);
        Http::assertNothingSent();
    }

    public function test_football_uses_the_original_timestamp_for_individual_picks_and_parlays_until_final_cancellation(): void
    {
        $fixture = FootballFixture::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]], 'final_snapshot' => ['fixture' => ['score' => ['fulltime' => ['home' => 2, 'away' => 1]]], 'detail' => []]]);
        $old = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now()->subDays(3), 'input_snapshot' => ['kickoff_at' => now()->subDays(2)->toIso8601String()]]);
        $pick = FootballPick::factory()->for($old)->create();
        $parlay = FootballPick::factory()->for($old)->create(['type' => 'parlay', 'market' => 'parlay', 'fingerprint' => 'parlay', 'legs' => [
            ['market' => 'result_1x2', 'selection' => 'home'], ['market' => 'goals_total', 'selection' => 'over', 'line' => 2.5],
        ]]);
        $unknown = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now()->subDays(3), 'input_snapshot' => []]);
        $unknownPick = FootballPick::factory()->for($unknown)->create(['fingerprint' => 'unknown']);
        $bet = PersonalBet::factory()->create(['football_pick_id' => $parlay->id, 'recommendation_snapshot' => app(PortfolioRecommendationService::class)->resolve('football', $parlay->id)]);
        app(FootballSettlementService::class)->settle($fixture, includeRetrospective: true);
        $this->assertSame('unresolved', $pick->refresh()->result);
        $this->assertSame('unresolved', $parlay->refresh()->result);
        $this->assertSame('unresolved', $unknownPick->refresh()->result);
        $this->assertSame('pending', $bet->refresh()->status);
        app(PostMatchReviewService::class)->refresh($fixture);
        $this->assertSame('rescheduled', $fixture->refresh()->post_match_review['mode']);
        $this->assertSame('unresolved', $fixture->post_match_review['picks'][0]['legs'][0]['result']);

        $fixture->update(['status' => 'CANC']);
        app(FootballSettlementService::class)->settle($fixture, includeRetrospective: true, correction: true);
        $this->assertSame('void', $pick->refresh()->result);
        $this->assertSame('void', $parlay->refresh()->result);
        $this->assertSame('void', $bet->refresh()->status);
        $this->assertSame($bet->stake_cents, $bet->return_cents);
        Http::assertNothingSent();
    }

    public function test_custom_parlay_with_a_rescheduled_leg_waits_for_house_rules_even_with_a_losing_leg(): void
    {
        $game = NflGame::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subDay(), 'finalized_at' => now(),
            'final_snapshot' => ['game' => ['scores' => ['home' => ['total' => 10], 'away' => ['total' => 20]]], 'detail' => []]]);
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->addHour()]);
        $bet = PersonalBet::factory()->create(['type' => 'parlay', 'custom_parlay_snapshot' => ['legs' => [
            ['league' => 'nfl', 'match_id' => $game->id, 'match' => ['kickoff_at' => $game->kickoff_at->toIso8601String()], 'market' => 'moneyline', 'selection' => 'home'],
            ['league' => 'football', 'match_id' => $fixture->id, 'match' => ['kickoff_at' => $fixture->kickoff_at->toIso8601String()], 'market' => 'result_1x2', 'selection' => 'home'],
        ]]]);
        DB::table('personal_bet_parlay_matches')->insert([
            ['personal_bet_id' => $bet->id, 'league' => 'nfl', 'match_id' => $game->id],
            ['personal_bet_id' => $bet->id, 'league' => 'football', 'match_id' => $fixture->id],
        ]);
        $service = app(PortfolioBetSettlementService::class);
        $service->settleBet($bet->id);
        $this->assertSame('lost', $bet->refresh()->status);
        $fixture->update(['kickoff_at' => now()->addDay(), 'status' => 'PST']);
        $service->settlePending();
        $this->assertSame('pending', $bet->refresh()->status);
        $this->assertNull($bet->automatic_settled_at);
        $this->assertTrue($bet->custom_parlay_results['legs'][1]['schedule_review']);
        $fixture->update(['kickoff_at' => now()->subHour(), 'status' => 'FT', 'finalized_at' => now(),
            'final_snapshot' => ['fixture' => ['score' => ['fulltime' => ['home' => 3, 'away' => 0]]]]]);
        $service->settleGame($fixture);
        $this->assertSame('pending', $bet->refresh()->status);
        $this->assertStringContainsString('reglas de la casa', $bet->custom_parlay_results['legs'][1]['reason']);
        Http::assertNothingSent();
    }
}
