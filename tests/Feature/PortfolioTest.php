<?php

namespace Tests\Feature;

use App\Models\BettingBudget;
use App\Models\PersonalBet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PortfolioTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'client_id' => Str::uuid()->toString(),
            'bet_date' => '2026-12-15',
            'sport' => 'american_football',
            'type' => 'individual',
            'description' => 'Apuesta personal',
            'stake' => '50.25',
            'odds' => '2.50',
            'status' => 'pending',
            'return_amount' => null,
            'settled_date' => null,
        ], $overrides);
    }

    public function test_portfolio_requires_a_verified_account(): void
    {
        $this->get(route('portfolio.index'))->assertRedirect(route('login'));
        $this->post(route('portfolio.store'), $this->payload())->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->get(route('portfolio.index'))->assertRedirect(route('verification.notice'));
        $this->put(route('portfolio.budget'), ['month' => '2026-12', 'amount' => '100'])->assertRedirect(route('verification.notice'));
    }

    public function test_bets_are_private_editable_and_idempotent(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreign = PersonalBet::factory()->for($other)->won()->create(['bet_date' => '2026-12-15', 'stake_cents' => 90000]);
        $payload = $this->payload(['user_id' => $other->id]);
        $this->actingAs($user)->from(route('portfolio.index'));
        $this->post(route('portfolio.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->post(route('portfolio.store'), $payload)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $user->personalBets()->count());
        $bet = $user->personalBets()->firstOrFail();
        $this->assertSame(5025, $bet->stake_cents);
        $this->assertNull($bet->netCents());
        $this->patch(route('portfolio.update', $foreign), $payload)->assertForbidden();
        $this->delete(route('portfolio.destroy', $foreign))->assertForbidden();
        $this->patch(route('portfolio.update', $bet), array_replace($payload, [
            'status' => 'won', 'return_amount' => '125.63', 'settled_date' => '2026-12-16',
        ]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(7538, $bet->refresh()->netCents());
        $this->get(route('portfolio.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
            ->component('portfolio/index')->has('bets', 1)->where('bets.0.id', $bet->id)
            ->where('monthly.net_cents', 7538)->where('lifetime.stake_cents', 5025));
        $this->delete(route('portfolio.destroy', $bet))->assertRedirect();
        $this->assertModelMissing($bet);
        $this->assertModelExists($foreign);
    }

    public function test_statistics_filters_and_budget_use_the_correct_period_and_user(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 20)->setTime(12, 0));
        $user = User::factory()->create();
        $base = ['bet_date' => '2026-12-15', 'stake_cents' => 5000];
        $make = fn (array $attrs) => PersonalBet::factory()->for($user)->create(array_replace($base, $attrs));
        $make(['status' => 'won', 'return_cents' => 30000, 'settled_date' => '2026-12-16']);
        $make(['status' => 'lost', 'return_cents' => 0, 'settled_date' => '2026-12-16', 'sport' => 'football', 'type' => 'parlay']);
        $make(['status' => 'void', 'return_cents' => 5000, 'settled_date' => '2026-12-16']);
        $make(['status' => 'cashout', 'return_cents' => 2500, 'settled_date' => '2026-12-16']);
        $make(['status' => 'pending', 'bet_date' => '2026-12-31']);
        $make(['bet_date' => '2026-11-10', 'status' => 'lost', 'return_cents' => 0, 'settled_date' => '2026-11-11']);
        $make(['bet_date' => '2025-12-10', 'status' => 'won', 'return_cents' => 10000, 'settled_date' => '2025-12-11']);
        PersonalBet::factory()->won()->create(['bet_date' => '2026-12-15']);
        BettingBudget::factory()->create(['month' => '2026-12-01', 'limit_cents' => 99999]);
        $this->actingAs($user)->from(route('portfolio.index'))
            ->put(route('portfolio.budget'), ['month' => '2026-12', 'amount' => '150.00'])->assertRedirect()->assertSessionHasNoErrors();
        $this
            ->put(route('portfolio.budget'), ['month' => '2026-12', 'amount' => '200.00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $user->bettingBudgets()->count());
        $this->get(route('portfolio.index', ['month' => '2026-12']))->assertInertia(fn (Assert $page) => $page
            ->component('portfolio/index')->has('bets', 5)->where('monthly.stake_cents', 25000)
            ->where('monthly.recovered_cents', 37500)->where('monthly.net_cents', 17500)
            ->where('monthly.pending_cents', 5000)->where('monthly.roi', 87.5)
            ->where('monthly.accuracy', 50)->where('monthly.evaluated', 2)
            ->where('monthly.average_stake_cents', 5000)->where('monthly.average_return_cents', 9375)
            ->where('days.2026-12-15.net_cents', 17500)->where('annual.net_cents', 12500)
            ->where('lifetime.net_cents', 17500)->where('years', [2026, 2025])
            ->where('bestMonth.month', '2026-12')->where('worstMonth.month', '2026-11')
            ->has('months', 12)->has('bySport', 2)->has('byType', 2)
            ->where('budget.limit_cents', 20000)->where('budget.spent_cents', 25000)
            ->where('budget.remaining_cents', -5000)->where('budget.percent_used', 125));
        $this->get(route('portfolio.index', ['month' => '2026-12', 'sport' => 'football', 'type' => 'parlay']))
            ->assertInertia(fn (Assert $page) => $page->has('bets', 1)->where('monthly.net_cents', -5000)
                ->where('monthly.roi', -100)->where('budget.spent_cents', 25000));
        $this->get(route('portfolio.index', ['month' => '2025-12']))
            ->assertInertia(fn (Assert $page) => $page->has('bets', 1)->where('monthly.net_cents', 5000)->where('budget.limit_cents', null));
        $this->put(route('portfolio.budget'), ['month' => '2026-12', 'amount' => null])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(0, $user->bettingBudgets()->count());
        $this->assertDatabaseCount('betting_budgets', 1);
    }

    public function test_validation_and_local_year_boundaries(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(23, 0));
        $user = User::factory()->create();
        $old = PersonalBet::factory()->for($user)->create(['bet_date' => '2026-12-15']);
        $this->actingAs($user)->get(route('portfolio.index'), ['X-PixelStats-Timezone' => 'Asia/Tokyo'])
            ->assertInertia(fn (Assert $page) => $page->where('today', '2027-01-01')
                ->where('month', '2027-01')->where('currentYear', 2027));
        $this->from(route('portfolio.index'));
        $this->post(route('portfolio.store'), $this->payload())->assertSessionHasErrors('bet_date');
        $this->post(route('portfolio.store'), $this->payload(['bet_date' => '2026-12-31']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('personal_bets', ['user_id' => $user->id, 'bet_date' => '2026-12-31']);
        $this->post(route('portfolio.store'), $this->payload(['bet_date' => '2027-01-01', 'stake' => '10.001']))->assertSessionHasErrors('stake');
        $this->post(route('portfolio.store'), $this->payload(['bet_date' => '2027-01-01', 'return_amount' => 10]))->assertSessionHasErrors('return_amount');
        foreach (['lost' => '10', 'void' => '1', 'won' => '50.25'] as $status => $returned) {
            $this->post(route('portfolio.store'), $this->payload([
                'bet_date' => '2027-01-01', 'status' => $status, 'return_amount' => $returned, 'settled_date' => '2027-01-01',
            ]))->assertSessionHasErrors('return_amount');
        }
        $this->post(route('portfolio.store'), $this->payload([
            'bet_date' => '2027-01-01', 'status' => 'won', 'return_amount' => '100', 'settled_date' => '2027-01-02',
        ]))->assertSessionHasErrors('settled_date');
        $this->post(route('portfolio.store'), $this->payload(['bet_date' => '2027-01-01']))->assertSessionHasNoErrors();
        $this->patch(route('portfolio.update', $old), $this->payload([
            'status' => 'lost', 'return_amount' => '0', 'settled_date' => '2027-01-01',
        ]))->assertSessionHasNoErrors();
        $this->assertSame(-5025, $old->refresh()->netCents());
        $this->assertSame(3, $user->personalBets()->count());
        $this->put(route('portfolio.budget'), ['month' => '2027-01', 'amount' => '0'])->assertSessionHasErrors('amount');
        $this->put(route('portfolio.budget'), ['month' => '2028-01', 'amount' => '10'])->assertSessionHasErrors('month');
    }

    public function test_calendar_includes_yesterday_when_it_falls_in_the_previous_year(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 31)->setTime(23, 0));
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('portfolio.index'), ['X-PixelStats-Timezone' => 'Asia/Tokyo'])
            ->assertInertia(fn (Assert $page) => $page
                ->where('today', '2027-01-01')->where('years', [2027, 2026]));
    }
}
