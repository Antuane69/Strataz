<?php

namespace Tests\Feature;

use App\Models\NflGame;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class HomeCalendarUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_calculates_calendar_update_without_sorting_full_game_rows(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC'));
        Http::preventStrayRequests();
        Http::fake(['v1.american-football.api-sports.io/games*' => Http::response(['errors' => [], 'response' => []])]);

        NflGame::factory()->create([
            'kickoff_at' => CarbonImmutable::parse('2027-01-01 15:00:00', 'UTC'),
            'calendar_updated_at' => CarbonImmutable::parse('2027-01-01 09:00:00', 'UTC'),
        ]);
        NflGame::factory()->create([
            'kickoff_at' => CarbonImmutable::parse('2027-01-01 16:00:00', 'UTC'),
            'calendar_updated_at' => CarbonImmutable::parse('2027-01-01 11:00:00', 'UTC'),
        ]);
        NflGame::factory()->create([
            'kickoff_at' => CarbonImmutable::parse('2027-01-02 00:00:00', 'UTC'),
            'calendar_updated_at' => CarbonImmutable::parse('2027-01-02 11:30:00', 'UTC'),
        ]);

        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->get(route('home'), ['X-PixelStats-Timezone' => 'UTC'])->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('calendarUpdatedAt', '2027-01-01T11:00:00+00:00'));

        $calendarAggregateQuery = collect($queries)->first(fn (string $query): bool => str_contains($query, 'nfl_games')
            && str_contains($query, 'calendar_updated_at') && str_contains($query, 'max('));

        $this->assertNotNull($calendarAggregateQuery);
        $this->assertStringNotContainsString('order by', $calendarAggregateQuery);
    }
}
