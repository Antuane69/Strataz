<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Services\FootballGoalModel;
use App\Services\PickPerformanceService;
use App\Services\PickSettlementService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PickPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function filters(array $overrides = []): array
    {
        return [...['league' => 'all', 'origin' => 'all', 'type' => 'all', 'market' => null, 'from' => null, 'to' => null, 'period' => 'day'], ...$overrides];
    }

    public function test_public_statistics_use_real_distinct_picks_and_keep_sports_and_origins_separate(): void
    {
        $kickoff = CarbonImmutable::parse('2027-01-01 02:00:00', 'UTC');
        $this->travelTo($kickoff->addDays(3));
        $game = NflGame::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $pregame = GameAnalysis::factory()->for($game)->create(['generated_at' => $kickoff->subHours(2)]);
        $retro = GameAnalysis::factory()->for($game)->create(['generated_at' => $kickoff->addHour()]);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'winner', 'odds' => 2.5, 'result' => 'won']);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'winner', 'odds' => 1.4, 'result' => 'lost']);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'spread', 'market' => 'spread', 'odds' => 1.8, 'result' => 'lost']);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'total', 'market' => 'total', 'odds' => 1.95, 'result' => 'push']);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'void', 'market' => 'Recepciones', 'odds' => 2, 'result' => 'void']);
        GamePick::factory()->for($pregame)->create(['fingerprint' => 'parlay', 'type' => 'parlay', 'market' => 'parlay', 'odds' => null, 'result' => 'won', 'legs' => [['market' => 'moneyline', 'selection' => 'home'], ['market' => 'total', 'selection' => 'over', 'line' => 40]]]);
        GamePick::factory()->for($retro)->create(['fingerprint' => 'retro-total', 'market' => 'total', 'odds' => 2, 'result' => 'lost']);
        $later = NflGame::factory()->create(['kickoff_at' => $kickoff->addHours(6)]);
        GamePick::factory()->for(GameAnalysis::factory()->for($later)->create(['generated_at' => $kickoff]))->create(['result' => 'pending']);

        $fixture = FootballFixture::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $this->assertSame($game->id, $fixture->id);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $kickoff->subHour()]);
        FootballPick::factory()->for($analysis)->create(['odds' => 1.8, 'result' => 'lost']);
        $reconstruction = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => $kickoff->addMinute()]);
        FootballPick::factory()->for($reconstruction)->create(['fingerprint' => 'retro', 'odds' => 2.0, 'result' => 'won']);
        $otherLeague = FootballFixture::factory()->create(['league_id' => 40, 'kickoff_at' => $kickoff]);
        FootballPick::factory()->for(FootballAnalysis::factory()->for($otherLeague)->create(['generated_at' => $kickoff->subHour()]))->create(['result' => 'won']);

        Http::preventStrayRequests();
        $this->get(route('public.estadisticas'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('public/estadisticas/page')->has('reports', 2)
            ->where('reports.0.league', 'nfl')->where('reports.0.stats.total', 7)->where('reports.0.stats.evaluated', 6)
            ->where('reports.0.stats.won', 2)->where('reports.0.stats.lost', 2)->where('reports.0.stats.push', 1)->where('reports.0.stats.void', 1)->where('reports.0.stats.pending', 1)
            ->where('reports.0.stats.pregame', 6)->where('reports.0.stats.retrospective', 1)->where('reports.0.stats.accuracy', 50)
            ->where('reports.0.stats.quoted', 5)->where('reports.0.stats.profit', -0.5)->where('reports.0.stats.roi', -10)
            ->where('reports.0.by_type.1.won', 1)->where('reports.0.by_type.1.quoted', 0)->where('reports.0.by_type.1.roi', null)
            ->where('reports.1.league', 'football')->where('reports.1.stats.total', 2)->where('reports.1.stats.evaluated', 2)->where('reports.1.stats.profit', 0));
        $summary = app(PickSettlementService::class)->summary();
        $this->assertSame(7, $summary['all']['total']);
        $this->assertSame(1, $summary['all']['retrospective']);

        $this->withHeader('X-PixelStats-Timezone', 'America/Mexico_City')->get(route('public.estadisticas', [
            'league' => 'nfl', 'origin' => 'retrospective', 'type' => 'individual', 'market' => 'total', 'from' => '2026-12-31', 'to' => '2026-12-31',
        ]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('reports', 1)->where('timezone', 'America/Mexico_City')->where('filters.origin', 'retrospective')
            ->where('reports.0.stats.total', 1)->where('reports.0.stats.roi', -100)
            ->where('reports.0.trend.0.period', '2026-12-31')->where('reports.0.trend.0.cumulative_profit', -1)
            ->where('reports.0.records.data.0.origin', 'retrospective')->where('reports.0.records.data.0.result', 'lost')->has('reports.0.models', 0));
        $this->get(route('public.estadisticas', ['league' => 'nfl', 'from' => '2027-01-01', 'to' => '2027-01-01']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('reports.0.stats.total', 1)->where('reports.0.stats.pending', 1)->where('reports.0.stats.evaluated', 0)->where('reports.0.stats.roi', null));
        Http::assertNothingSent();
    }

    public function test_model_calibration_is_versioned_and_uses_only_valid_pregame_binary_results(): void
    {
        $kickoff = CarbonImmutable::parse('2027-01-01 12:00:00', 'UTC');
        $this->travelTo($kickoff->addDays(5));
        $first = FootballFixture::factory()->create(['kickoff_at' => $kickoff, 'status' => 'FT']);
        $second = FootballFixture::factory()->create(['kickoff_at' => $kickoff->addDay(), 'status' => 'FT']);
        $analyses = [
            FootballAnalysis::factory()->for($first)->create(['generated_at' => $kickoff->subHour()]),
            FootballAnalysis::factory()->for($second)->create(['generated_at' => $kickoff->addDay()->subHour()]),
        ];
        $version = FootballGoalModel::VERSION;
        $leg = fn ($probability, $model = null): array => [['market' => 'result_1x2', 'selection' => 'home', 'estimate' => ['version' => $model ?? $version, 'conditional_win_probability' => $probability]]];
        foreach (range(1, 20) as $id) {
            FootballPick::factory()->for($analyses[$id <= 10 ? 0 : 1])->create(['fingerprint' => 'calibration-'.$id, 'result' => $id <= 15 ? 'won' : 'lost', 'legs' => $leg(0.6)]);
        }
        FootballPick::factory()->for($analyses[0])->create(['fingerprint' => 'push', 'result' => 'push', 'legs' => $leg(0.6)]);
        FootballPick::factory()->for($analyses[0])->create(['fingerprint' => 'pending', 'result' => 'pending', 'legs' => $leg(0.6)]);
        FootballPick::factory()->for($analyses[0])->create(['fingerprint' => 'invalid', 'result' => 'won', 'legs' => $leg(1.1)]);
        FootballPick::factory()->for($analyses[0])->create(['fingerprint' => 'other-model', 'result' => 'won', 'legs' => $leg(0.8, 'football-model-v2')]);
        FootballPick::factory()->for($analyses[0])->create(['fingerprint' => 'parlay', 'type' => 'parlay', 'market' => 'parlay', 'result' => 'won', 'legs' => $leg(0.6)]);
        $retro = FootballAnalysis::factory()->for($second)->create(['generated_at' => $second->kickoff_at->addMinute()]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'retro', 'result' => 'lost', 'legs' => $leg(0.6)]);
        FootballPick::factory()->for($retro)->create(['fingerprint' => 'calibration-20', 'result' => 'won', 'legs' => $leg(0.99)]);
        $rescheduled = FootballAnalysis::factory()->for($second)->create(['generated_at' => $kickoff->subDays(2), 'input_snapshot' => ['kickoff_at' => $kickoff->toIso8601String()]]);
        FootballPick::factory()->for($rescheduled)->create(['fingerprint' => 'rescheduled', 'result' => 'won', 'legs' => $leg(0.6)]);

        Http::preventStrayRequests();
        $service = app(PickPerformanceService::class);
        $report = $service->report('football', $this->filters(), 'UTC', 2);
        $models = collect($report['models'])->keyBy('version');
        $poisson = $models[$version];
        $this->assertSame(23, $poisson['published']);
        $this->assertSame(20, $poisson['sample']);
        $this->assertEqualsWithDelta(0.21, $poisson['brier'], 1e-10);
        $this->assertSame(20, $poisson['bins'][0]['count']);
        $this->assertEquals(60, $poisson['bins'][0]['expected']);
        $this->assertEquals(75, $poisson['bins'][0]['observed']);
        $this->assertNull($poisson['evolution'][0]['brier']);
        $this->assertSame(20, $poisson['evolution'][1]['cumulative_count']);
        $this->assertEqualsWithDelta(0.21, $poisson['evolution'][1]['brier'], 1e-10);
        $this->assertSame(1, $models['football-model-v2']['sample']);
        $this->assertNull($models['football-model-v2']['brier']);
        $this->assertSame(27, $report['records']['total']);
        $this->assertSame(2, $report['records']['page']);
        $this->assertCount(PickPerformanceService::PAGE_SIZE, $report['records']['data']);
        $this->assertSame(3, $report['records']['last_page']);
        $this->assertSame(21, $report['stats']['calibration_count']);
        $filtered = $service->report('football', $this->filters(['from' => '2027-01-02', 'to' => '2027-01-02', 'origin' => 'pregame', 'period' => 'month']), 'UTC', 100);
        $this->assertSame('2027-01-01', $filtered['trend'][0]['period']);
        $this->assertSame(10, $filtered['models'][0]['sample']);
        $this->assertNull($filtered['models'][0]['brier']);
        $this->assertSame(1, $filtered['records']['page']);
    }

    public function test_empty_reports_and_invalid_date_range_do_not_invent_results(): void
    {
        Http::preventStrayRequests();
        $this->get(route('public.estadisticas', ['from' => '2027-02-01', 'to' => '2027-01-01']))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('rangeError', 'El rango de fechas era inválido y se restableció.')->where('filters.from', null)->has('reports', 2)
            ->where('reports.0.stats.total', 0)->where('reports.0.stats.accuracy', null)->where('reports.0.stats.roi', null)
            ->has('reports.0.trend', 0)->has('reports.0.models', 0)->has('reports.0.records.data', 0)->where('reports.1.stats.evaluated', 0));
        Http::assertNothingSent();
    }
}
