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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioRecommendationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(23, 0));
        Http::preventStrayRequests();
    }

    private function entry(string $league, int $pick): string
    {
        return route('portfolio.index', ['recommendation_league' => $league, 'recommendation_pick' => $pick]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'client_id' => Str::uuid()->toString(), 'bet_date' => '2026-12-31', 'stake' => '50.25', 'odds' => '2.40',
        ], $overrides);
    }

    public function test_recommendation_entry_requires_login_and_verification_and_resumes_after_login(): void
    {
        $pick = GamePick::factory()->create();
        $entry = $this->entry('nfl', $pick->id);
        $this->get($entry)->assertRedirect(route('login'))->assertSessionHas('url.intended', $entry);
        $this->post(route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $pick->id]), $this->payload())
            ->assertRedirect(route('login'));
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect($entry);
        $this->get($entry)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('portfolio/index')->where('recommendation.pick_id', $pick->id));

        $unverified = User::factory()->unverified()->create();
        $this->actingAs($unverified)->get($entry)->assertRedirect(route('verification.notice'))->assertSessionHas('url.intended', $entry);
        $this->post(route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $pick->id]), $this->payload())
            ->assertRedirect(route('verification.notice'));
        $this->assertDatabaseCount('personal_bets', 0);
        $verification = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $unverified->id, 'hash' => sha1($unverified->email),
        ]);
        $this->get($verification)->assertRedirect($entry);
    }

    public function test_nfl_pick_prefill_uses_original_version_and_saves_actual_amount_idempotently(): void
    {
        $user = User::factory()->create();
        $game = NflGame::factory()->create(['kickoff_at' => now()->subDay()]);
        $game->homeTeam->update(['name' => 'Dallas Cowboys']);
        $game->awayTeam->update(['name' => 'Jacksonville Jaguars']);
        $original = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $pick = GamePick::factory()->for($original)->create(['market' => 'spread', 'selection' => 'home', 'line' => -3.5, 'odds' => 1.85, 'result' => 'won']);
        $newVersion = GameAnalysis::factory()->for($game)->create(['generated_at' => now()]);
        $otherPick = GamePick::factory()->for($newVersion)->create();
        $entry = $this->entry('nfl', $pick->id);
        $this->actingAs($user)->get($entry, ['X-PixelStats-Timezone' => 'America/Mexico_City'])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('portfolio/index')
            ->where('recommendation.league', 'nfl')->where('recommendation.type', 'individual')
            ->where('recommendation.analysis_id', $original->id)->where('recommendation.pick_id', $pick->id)
            ->where('recommendation.recommended_odds', '1.85')
            ->where('recommendation.description', 'NFL · Dallas Cowboys vs Jacksonville Jaguars · Spread: Dallas Cowboys -3.5')
            ->where('today', '2026-12-31'));
        $payload = $this->payload([
            'sport' => 'football', 'type' => 'parlay', 'description' => 'Alterada en cliente', 'status' => 'won',
            'return_amount' => '90', 'settled_date' => '2026-12-31', 'user_id' => User::factory()->create()->id,
            'football_pick_id' => 999, 'recommendation_snapshot' => ['analysis_id' => 999],
        ]);
        $route = route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $pick->id]);
        $redirect = route('portfolio.index', ['month' => '2026-12', 'day' => '2026-12-31']);
        $this->from($entry)->post($route, $payload)->assertRedirect($redirect)->assertSessionHasNoErrors();
        $this->post($route, $payload)->assertRedirect($redirect)->assertSessionHasNoErrors();
        $this->assertSame(1, $user->personalBets()->count());
        $bet = $user->personalBets()->firstOrFail();
        $this->assertEquals($pick->id, $bet->nfl_pick_id);
        $this->assertNull($bet->football_pick_id);
        $this->assertSame($original->id, $bet->recommendation_snapshot['analysis_id']);
        $this->assertSame('american_football', $bet->sport);
        $this->assertSame('individual', $bet->type);
        $this->assertSame(5025, $bet->stake_cents);
        $this->assertSame('2.40', $bet->odds);
        $this->assertSame('pending', $bet->status);
        $this->assertNull($bet->return_cents);
        $this->assertNull($bet->settled_date);
        $this->get($redirect)->assertInertia(fn (Assert $page) => $page
            ->where('selectedDate', '2026-12-31')->where('recommendation', null)
            ->where('bets.0.recommendation.league_name', 'NFL')->where('bets.0.recommendation.analysis_id', $original->id)
            ->where('monthly.pending_cents', 5025)->where('budget.spent_cents', 5025)->where('days.2026-12-31.count', 1));

        $this->post(route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $otherPick->id]), $payload)->assertSessionHasErrors('client_id');
        $this->assertDatabaseCount('personal_bets', 1);
    }

    public function test_football_parlay_has_no_invented_quote_and_can_be_settled_privately(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $fixture = FootballFixture::factory()->create(['status' => 'FT', 'kickoff_at' => now()->subDay()]);
        $fixture->homeTeam->update(['name' => 'Tottenham']);
        $fixture->awayTeam->update(['name' => 'Brighton']);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now(), 'content' => ['mode' => 'retrospective']]);
        $pick = FootballPick::factory()->for($analysis)->create([
            'type' => 'parlay', 'market' => 'parlay', 'selection' => 'same_game', 'odds' => null, 'bookmaker' => null, 'result' => 'won',
            'legs' => [
                ['market' => 'team_corners', 'team_side' => 'home', 'selection' => 'over', 'line' => 4.5, 'odds' => 1.8],
                ['market' => 'player_shots', 'player_name' => 'Alex Garcia', 'player_id' => 10, 'selection' => 'at_least', 'line' => 2, 'odds' => 1.6],
            ],
        ]);
        $entry = $this->entry('football', $pick->id);
        $this->actingAs($user)->get($entry)->assertInertia(fn (Assert $page) => $page
            ->where('recommendation.league_name', 'Premier League')
            ->where('recommendation.type', 'parlay')->where('recommendation.mode', 'retrospective')
            ->where('recommendation.recommended_odds', null)
            ->where('recommendation.selections.0.label', 'Tiros de esquina del equipo: Tottenham · Más de 4.5')
            ->where('recommendation.selections.1.label', 'Tiros del jugador: Alex Garcia · 2+'));
        $payload = $this->payload(['stake' => '100', 'odds' => '3.15']);
        $this->from($entry)->post(route('portfolio.recommendation.store', ['league' => 'football', 'pick' => $pick->id]), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $bet = $user->personalBets()->sole();
        $snapshot = $bet->recommendation_snapshot;
        $this->assertEquals($pick->id, $bet->football_pick_id);
        $this->assertNull($bet->nfl_pick_id);
        $this->assertSame($analysis->id, $snapshot['analysis_id']);
        $this->assertSame('football', $bet->sport);
        $this->assertSame('parlay', $bet->type);
        $this->assertSame('3.15', $bet->odds);
        $this->assertSame('pending', $bet->status);

        $settlement = [
            'bet_date' => '2026-12-31', 'sport' => 'football', 'type' => 'parlay',
            'description' => 'Mi apuesta real', 'stake' => '100', 'odds' => '3.15',
            'status' => 'won', 'settled_date' => '2026-12-31', 'return_amount' => '315',
        ];
        $this->actingAs($other)->patch(route('portfolio.update', $bet), $settlement)->assertForbidden();
        $this->actingAs($other)->delete(route('portfolio.destroy', $bet))->assertForbidden();
        $this->get(route('portfolio.index'))->assertInertia(fn (Assert $page) => $page->has('bets', 0));
        $this->actingAs($user)->from(route('portfolio.index'))->patch(route('portfolio.update', $bet), array_replace($settlement, ['sport' => 'basketball']))->assertSessionHasErrors('sport');
        $this->patch(route('portfolio.update', $bet), $settlement)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(21500, $bet->refresh()->netCents());
        $this->assertSame($snapshot, $bet->recommendation_snapshot);
        $this->get(route('portfolio.index'))->assertInertia(fn (Assert $page) => $page
            ->where('bets.0.recommendation.match_url', route('football.show', $fixture, absolute: false))
            ->where('monthly.net_cents', 21500)->where('budget.spent_cents', 10000));

        $pick->delete();
        $this->assertNull($bet->refresh()->football_pick_id);
        $this->assertSame($snapshot, $bet->recommendation_snapshot);
        $this->get(route('portfolio.index'))->assertInertia(fn (Assert $page) => $page
            ->where('bets.0.recommendation.match_url', null)->where('bets.0.recommendation.pick_id', $pick->id));
    }

    public function test_invalid_sources_dates_and_amounts_are_rejected_and_manual_bets_cannot_forge_a_link(): void
    {
        $user = User::factory()->create();
        $pick = GamePick::factory()->create();
        $this->actingAs($user)->get($this->entry('other', $pick->id))->assertNotFound();
        $this->get($this->entry('football', $pick->id))->assertNotFound();
        $this->get(route('portfolio.index', ['recommendation_league' => 'nfl']))->assertNotFound();
        $entry = $this->entry('nfl', $pick->id);
        $this->get($entry)->assertOk();
        $route = route('portfolio.recommendation.store', ['league' => 'nfl', 'pick' => $pick->id]);
        $this->from($entry)->post($route, $this->payload(['stake' => '0.001', 'odds' => '0.50', 'bet_date' => '2025-12-31']))
            ->assertSessionHasErrors(['stake', 'odds']);
        $this->post($route, $this->payload(['bet_date' => '2025-12-31']))->assertSessionHasErrors('bet_date');
        $this->assertDatabaseCount('personal_bets', 0);

        $payload = $this->payload([
            'sport' => 'basketball', 'type' => 'individual', 'description' => 'Manual', 'status' => 'pending',
            'nfl_pick_id' => $pick->id, 'recommendation_snapshot' => ['league' => 'nfl'],
        ]);
        $this->post(route('portfolio.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $bet = PersonalBet::sole();
        $this->assertNull($bet->nfl_pick_id);
        $this->assertNull($bet->recommendation_snapshot);
        $this->post($route, $payload)->assertSessionHasErrors('client_id');
        $this->assertSame('Manual', $bet->refresh()->description);
    }
}
