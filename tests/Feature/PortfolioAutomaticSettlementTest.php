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
use App\Services\PickSettlementService;
use App\Services\PortfolioRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioAutomaticSettlementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2027, 1, 1)->setTime(2, 30));
        Http::preventStrayRequests();
    }

    private function nflGame(array $attributes = []): NflGame
    {
        return NflGame::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subHours(4), 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 27], 'away' => ['total' => 20]],
            ...$attributes,
        ]);
    }

    private function linked(GamePick|FootballPick $pick, array $attributes = []): PersonalBet
    {
        $league = $pick instanceof GamePick ? 'nfl' : 'football';
        $recommendation = app(PortfolioRecommendationService::class)->resolve($league, $pick->id);

        return PersonalBet::factory()->create([
            'bet_date' => '2026-12-31', 'bet_timezone' => 'America/Mexico_City',
            'sport' => $recommendation['sport'], 'type' => $recommendation['type'], 'description' => $recommendation['description'],
            'odds' => '1.85', 'stake_cents' => 5025, 'status' => 'pending',
            'nfl_pick_id' => $league === 'nfl' ? $pick->id : null,
            'football_pick_id' => $league === 'football' ? $pick->id : null,
            'recommendation_snapshot' => $recommendation,
            ...$attributes,
        ]);
    }

    public function test_nfl_closure_settles_linked_bets_using_personal_amounts_and_preserves_manual_records(): void
    {
        $game = $this->nflGame();
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $winner = GamePick::factory()->for($analysis)->create();
        $loser = GamePick::factory()->for($analysis)->create(['selection' => 'away']);
        $push = GamePick::factory()->for($analysis)->create(['market' => 'total', 'selection' => 'over', 'line' => 47]);
        $parlay = GamePick::factory()->for($analysis)->create(['market' => 'parlay', 'type' => 'parlay', 'odds' => null, 'legs' => [
            ['market' => 'moneyline', 'selection' => 'home'], ['market' => 'total', 'selection' => 'over', 'line' => 40],
        ]]);
        $ambiguous = GamePick::factory()->for($analysis)->create(['market' => 'parlay', 'type' => 'parlay', 'odds' => null, 'legs' => [
            ['market' => 'moneyline', 'selection' => 'home'], ['market' => 'total', 'selection' => 'over', 'line' => 47],
        ]]);
        $wonBet = $this->linked($winner);
        $secondUser = $this->linked($winner, ['stake_cents' => 20000, 'odds' => '2.35']);
        $lostBet = $this->linked($loser, ['odds' => null]);
        $pushBet = $this->linked($push);
        $parlayBet = $this->linked($parlay, ['stake_cents' => 10000, 'odds' => '3.45']);
        $pending = $this->linked($ambiguous);
        $withoutOdds = $this->linked($winner, ['odds' => null]);
        $cashedOut = $this->linked($winner, ['status' => 'cashout', 'return_cents' => 6500, 'settled_date' => '2026-12-31']);
        $manual = PersonalBet::factory()->create();

        app(PickSettlementService::class)->settle($game, includeRetrospective: true);

        $this->assertSame('won', $wonBet->refresh()->status);
        $this->assertSame(9296, $wonBet->return_cents);
        $this->assertSame(4271, $wonBet->netCents());
        $this->assertSame('2026-12-31', $wonBet->settled_date->toDateString());
        $this->assertSame('won', $wonBet->automatic_result);
        $this->assertNotNull($wonBet->automatic_settled_at);
        $this->assertSame(47000, $secondUser->refresh()->return_cents);
        $this->assertSame('lost', $lostBet->refresh()->status);
        $this->assertSame(0, $lostBet->return_cents);
        $this->assertSame('void', $pushBet->refresh()->status);
        $this->assertSame('push', $pushBet->automatic_result);
        $this->assertSame(5025, $pushBet->return_cents);
        $this->assertSame(34500, $parlayBet->refresh()->return_cents);
        $this->assertSame('pending', $pending->refresh()->status);
        $this->assertSame('pending', $withoutOdds->refresh()->status);
        $this->assertSame('cashout', $cashedOut->refresh()->status);
        $this->assertSame(6500, $cashedOut->return_cents);
        $this->assertNull($cashedOut->automatic_settled_at);
        $this->assertSame('pending', $manual->refresh()->status);
        $settledAt = $wonBet->automatic_settled_at->toIso8601String();
        $this->travel(15)->minutes();
        app(PickSettlementService::class)->settle($game, includeRetrospective: true);
        $this->artisan('pixelstats:settle-personal-bets')->expectsOutput('Apuestas personales liquidadas: 0.')->assertSuccessful();
        $this->assertSame($settledAt, $wonBet->refresh()->automatic_settled_at->toIso8601String());
        Http::assertNothingSent();
    }

    public function test_football_parlay_and_player_market_are_settled_and_missing_quote_can_be_supplied_later(): void
    {
        $fixture = FootballFixture::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subHours(4), 'finalized_at' => now(),
            'scores' => ['home' => ['total' => 2], 'away' => ['total' => 1]],
        ]);
        $fixture->update(['final_snapshot' => ['fixture' => [
            'teams' => ['home' => ['id' => $fixture->homeTeam->external_id], 'away' => ['id' => $fixture->awayTeam->external_id]],
            'players' => [['team' => ['id' => $fixture->homeTeam->external_id], 'players' => [[
                'player' => ['id' => 10, 'name' => 'Alex Garcia'],
                'statistics' => [['games' => ['minutes' => 90], 'shots' => ['total' => 4]]],
            ]]]],
        ]]]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $player = FootballPick::factory()->for($analysis)->create(['market' => 'player_shots', 'selection' => 'at_least', 'line' => 2, 'legs' => [
            ['market' => 'player_shots', 'selection' => 'at_least', 'line' => 2, 'team_side' => 'home', 'player_id' => 10, 'player_name' => 'Alex Garcia'],
        ]]);
        $parlay = FootballPick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'odds' => null, 'legs' => [
            ['market' => 'result_1x2', 'selection' => 'home'], ['market' => 'goals_total', 'selection' => 'over', 'line' => 2.5],
        ]]);
        $playerBet = $this->linked($player, ['stake_cents' => 10000, 'odds' => '2.40']);
        $user = User::factory()->create();
        $parlayBet = $this->linked($parlay, ['user_id' => $user->id, 'stake_cents' => 10000, 'odds' => null]);
        app(FootballSettlementService::class)->settle($fixture, includeRetrospective: true);
        $this->assertSame('won', $player->refresh()->result);
        $this->assertSame(24000, $playerBet->refresh()->return_cents);
        $this->assertSame('won', $parlay->refresh()->result);
        $this->assertSame('pending', $parlayBet->refresh()->status);
        $this->actingAs($user)->get(route('portfolio.index', ['month' => '2026-12']), ['X-PixelStats-Timezone' => 'America/Mexico_City'])
            ->assertInertia(fn (Assert $page) => $page->where('bets.0.linked_result', 'won')->where('bets.0.automatic_settled_at', null)->where('monthly.pending_cents', 10000));

        $payload = [
            'bet_date' => '2026-12-31', 'sport' => 'football', 'type' => 'parlay', 'description' => $parlayBet->description,
            'stake' => '100', 'odds' => '3.15', 'status' => 'pending',
        ];
        $this->from(route('portfolio.index'))->patch(route('portfolio.update', $parlayBet), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('won', $parlayBet->refresh()->status);
        $this->assertSame(31500, $parlayBet->return_cents);
        $this->assertSame('won', $parlayBet->automatic_result);
        $this->get(route('portfolio.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
            ->where('bets.0.automatic_result', 'won')->where('monthly.net_cents', 21500)->where('monthly.pending_cents', 0)
            ->where('budget.spent_cents', 10000));

        // A manual correction records the real amount credited by the bookmaker.
        $this->patch(route('portfolio.update', $parlayBet), array_replace($payload, [
            'status' => 'cashout', 'return_amount' => '150', 'settled_date' => '2026-12-31',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('cashout', $parlayBet->refresh()->status);
        $this->assertNull($parlayBet->automatic_settled_at);
        $this->assertNull($parlayBet->automatic_result);
        $this->artisan('pixelstats:settle-personal-bets')->assertSuccessful();
        $this->assertSame(15000, $parlayBet->refresh()->return_cents);
    }

    public function test_unconfirmed_matches_are_not_settled_and_reconciliation_handles_older_entries(): void
    {
        $game = $this->nflGame(['finalized_at' => null]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pick = GamePick::factory()->for($analysis)->create();
        $bet = $this->linked($pick, ['bet_timezone' => null]);
        app(PickSettlementService::class)->settle($game);
        $this->assertSame('won', $pick->refresh()->result);
        $this->assertSame('pending', $bet->refresh()->status);
        $this->artisan('pixelstats:settle-personal-bets')->expectsOutput('Apuestas personales liquidadas: 0.')->assertSuccessful();
        $game->update(['finalized_at' => now()]);
        $future = $this->linked($pick, ['bet_date' => '2027-01-02', 'bet_timezone' => 'UTC']);
        $deleted = $this->linked(GamePick::factory()->for($analysis)->create());
        $deleted->nflPick->delete();
        $this->artisan('pixelstats:settle-personal-bets')->expectsOutput('Apuestas personales liquidadas: 1.')->assertSuccessful();
        $this->assertSame('won', $bet->refresh()->status);
        $this->assertSame('2027-01-01', $bet->settled_date->toDateString());
        $this->assertSame('pending', $future->refresh()->status);
        $this->assertSame('pending', $deleted->refresh()->status);
        $this->travelTo(now('UTC')->addDay());
        $this->artisan('pixelstats:settle-personal-bets')->expectsOutput('Apuestas personales liquidadas: 1.')->assertSuccessful();
        $this->assertSame('2027-01-02', $future->refresh()->settled_date->toDateString());
    }

    public function test_late_registration_is_settled_immediately_and_tiny_returns_round_to_cents(): void
    {
        $game = $this->nflGame(['kickoff_at' => now()->subDays(2), 'finalized_at' => now()->subDay()]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subDay()]);
        $pick = GamePick::factory()->for($analysis)->create(['result' => 'won', 'settled_at' => now()->subDay()]);
        $user = User::factory()->create();
        $entry = route('portfolio.index', ['recommendation_league' => 'nfl', 'recommendation_pick' => $pick->id]);
        $this->actingAs($user)->get($entry, ['X-PixelStats-Timezone' => 'America/Mexico_City'])->assertOk();
        $payload = ['client_id' => Str::uuid()->toString(), 'bet_date' => '2026-12-31', 'stake' => '0.01', 'odds' => '1.01'];
        $route = route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $pick->id]);
        $this->from($entry)->post($route, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $bet = $user->personalBets()->sole();
        $this->assertSame('won', $bet->status);
        $this->assertSame(1, $bet->return_cents);
        $this->assertSame(0, $bet->netCents());
        $this->assertSame('2026-12-31', $bet->settled_date->toDateString());
        $this->assertSame('America/Mexico_City', $bet->bet_timezone);
        $this->post($route, $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $user->personalBets()->count());
        $this->from(route('portfolio.index'))->patch(route('portfolio.update', $bet), [
            ...$payload, 'sport' => 'american_football', 'type' => 'individual', 'description' => 'Nota editada',
            'status' => 'won', 'return_amount' => '0.01', 'settled_date' => '2026-12-31',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($bet->refresh()->automatic_settled_at);
        Http::assertNothingSent();
    }

    public function test_cancelled_match_refunds_linked_bet_even_without_odds(): void
    {
        $fixture = FootballFixture::factory()->create(['status' => 'CANC', 'kickoff_at' => now()->subHours(4), 'finalized_at' => now()]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $fixture->kickoff_at->subHour()]);
        $pick = FootballPick::factory()->for($analysis)->create();
        $bet = $this->linked($pick, ['odds' => null]);
        app(FootballSettlementService::class)->settle($fixture);
        $this->assertSame('void', $bet->refresh()->status);
        $this->assertSame('void', $bet->automatic_result);
        $this->assertSame($bet->stake_cents, $bet->return_cents);
    }
}
