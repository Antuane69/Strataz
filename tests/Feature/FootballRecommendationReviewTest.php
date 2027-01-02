<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Services\FootballGoalModel;
use App\Services\FootballRecommendationReviewService;
use App\Services\OddsHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FootballRecommendationReviewTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config(['pixelstats.football.key' => 'football-test']);
        Http::preventStrayRequests();
    }

    public function test_pregame_recommendations_are_revaluated_from_saved_quotes_without_replacing_the_published_pick(): void
    {
        $fixture = FootballFixture::factory()->create([
            'kickoff_at' => now()->addHours(4), 'status' => 'NS', 'detail_status' => 'ready',
            'detail_requested_at' => now(), 'detail_updated_at' => now(), 'next_refresh_at' => now()->addHour(),
        ]);
        $this->seedGoalHistory($fixture);
        $goals = app(FootballGoalModel::class);
        $publishedModel = $goals->predict($fixture, now()->subHour()->toImmutable());
        $publishedOver = [
            'market' => 'goals_total', 'selection' => 'over', 'line' => 2.5, 'odds' => 2.0,
            'bookmaker' => 'Casa', 'observed_at' => now()->subHour()->toIso8601String(),
        ];
        $publishedUnder = [
            'market' => 'goals_total', 'selection' => 'under', 'line' => 2.5, 'odds' => 2.0,
            'bookmaker' => 'Casa', 'observed_at' => now()->subHour()->toIso8601String(),
        ];
        $publishedPlayer = [
            'market' => 'player_shots', 'selection' => 'over', 'line' => 2.5, 'odds' => 2.0,
            'bookmaker' => 'Casa', 'player_name' => 'Jugador Uno', 'team_side' => 'home',
            'observed_at' => now()->subHour()->toIso8601String(),
        ];
        $publishedOver['estimate'] = $goals->quoteEstimate($publishedOver, $publishedModel, expandTotals: true);
        $publishedUnder['estimate'] = $goals->quoteEstimate($publishedUnder, $publishedModel, expandTotals: true);
        $analysis = FootballAnalysis::factory()->for($fixture)->create([
            'generated_at' => now()->subHour(),
            'input_snapshot' => [
                'kickoff_at' => $fixture->kickoff_at->toIso8601String(), 'goal_model' => $publishedModel,
                'available_markets' => [$publishedOver, $publishedUnder, $publishedPlayer],
            ],
            'content' => ['mode' => 'pregame', 'headline' => 'Publicado', 'summary' => 'Resumen original.', 'factors' => [], 'risks' => []],
        ]);
        $overPick = $analysis->picks()->create([
            'type' => 'individual', 'market' => 'goals_total', 'selection' => 'over', 'line' => 2.5,
            'odds' => 2.0, 'bookmaker' => 'Casa', 'legs' => [$publishedOver], 'reasoning' => 'Pick publicado.',
            'source_refs' => ['sports'], 'fingerprint' => hash('sha256', 'published-over'), 'result' => 'pending',
        ]);
        $underPick = $analysis->picks()->create([
            'type' => 'individual', 'market' => 'goals_total', 'selection' => 'under', 'line' => 2.5,
            'odds' => 2.0, 'bookmaker' => 'Casa', 'legs' => [$publishedUnder], 'reasoning' => 'Otra línea publicada.',
            'source_refs' => ['sports'], 'fingerprint' => hash('sha256', 'published-under'), 'result' => 'pending',
        ]);
        $unavailablePick = $analysis->picks()->create([
            'type' => 'individual', 'market' => 'player_shots', 'selection' => 'over', 'line' => 2.5,
            'odds' => 2.0, 'bookmaker' => 'Casa', 'legs' => [$publishedPlayer], 'reasoning' => 'Mercado publicado.',
            'source_refs' => ['sports'], 'fingerprint' => hash('sha256', 'published-player-shots'), 'result' => 'pending',
        ]);
        $parlay = $analysis->picks()->create([
            'type' => 'parlay', 'market' => 'parlay', 'selection' => 'same_game', 'odds' => null,
            'legs' => [$publishedOver, $publishedUnder], 'reasoning' => 'Parlay publicado.',
            'source_refs' => ['sports'], 'fingerprint' => hash('sha256', 'published-parlay'), 'result' => 'pending',
        ]);
        app(OddsHistoryService::class)->record($fixture, [
            ['market' => 'goals_total', 'selection' => 'over', 'line' => 2.5, 'odds' => 1.7, 'bookmaker' => 'Casa', 'observed_at' => now()->subMinutes(5)->toIso8601String()],
            ['market' => 'goals_total', 'selection' => 'under', 'line' => 3.5, 'odds' => 1.9, 'bookmaker' => 'Casa', 'observed_at' => now()->subMinutes(5)->toIso8601String()],
        ], now()->toIso8601String());

        $review = app(FootballRecommendationReviewService::class)->review($fixture->fresh(), $analysis->fresh('picks'));

        $this->assertSame('changed', $review['picks'][$overPick->id]['status']);
        $this->assertSame(1.7, $review['picks'][$overPick->id]['legs'][0]['current_offer']['odds']);
        $this->assertNotNull($review['picks'][$overPick->id]['legs'][0]['current_probability']);
        $this->assertSame('line_changed', $review['picks'][$underPick->id]['status']);
        $this->assertSame(3.5, $review['picks'][$underPick->id]['legs'][0]['current_offer']['line']);
        $this->assertSame('market_unavailable', $review['picks'][$unavailablePick->id]['status']);
        $this->assertSame('line_changed', $review['picks'][$parlay->id]['status']);
        $this->assertCount(2, $review['picks'][$parlay->id]['legs']);

        $this->get(route('football.show', $fixture))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('analysis.picks.0.recommendation_review.status', 'changed')
            ->where('analysis.picks.1.recommendation_review.status', 'line_changed'));
        $this->assertSame(2.0, $overPick->refresh()->odds);
        $this->assertSame('Publicado', $analysis->refresh()->content['headline']);
        $this->assertSame(3, DB::table('football_picks')->where('football_analysis_id', $analysis->id)->where('type', 'individual')->count());
        Http::assertNothingSent();
    }

    public function test_old_local_quote_capture_is_reported_as_unconfirmed_instead_of_current(): void
    {
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->addHours(4), 'status' => 'NS']);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now()->subHour(), 'content' => ['mode' => 'pregame']]);
        $quote = ['market' => 'result_1x2', 'selection' => 'home', 'line' => null, 'odds' => 2.0, 'bookmaker' => 'Casa'];
        $pick = $analysis->picks()->create([
            'type' => 'individual', 'market' => 'result_1x2', 'selection' => 'home', 'odds' => 2.0, 'bookmaker' => 'Casa',
            'legs' => [$quote], 'reasoning' => 'Pick publicado.', 'source_refs' => ['sports'],
            'fingerprint' => hash('sha256', 'old-local-pick'), 'result' => 'pending',
        ]);
        app(OddsHistoryService::class)->record($fixture, [[...$quote, 'observed_at' => now()->subHours(4)->toIso8601String()]], now()->subHours(4)->toIso8601String());

        $review = app(FootballRecommendationReviewService::class)->review($fixture, $analysis->fresh('picks'));

        $this->assertSame('unknown', $review['picks'][$pick->id]['status']);
        $this->assertNull($review['picks'][$pick->id]['legs'][0]['current_offer']);
        Http::assertNothingSent();
    }

    public function test_mixed_capture_does_not_present_stale_alternatives_or_different_players_as_current(): void
    {
        $fixture = FootballFixture::factory()->create(['kickoff_at' => now()->addHours(4)]);
        $analysis = FootballAnalysis::factory()->for($fixture)->create(['generated_at' => now()->subHour()]);
        $line = ['market' => 'goals_total', 'selection' => 'over', 'line' => 2.5, 'odds' => 2.0, 'bookmaker' => 'Casa'];
        $player = ['market' => 'player_shots', 'selection' => 'over', 'line' => 2.5, 'player_name' => 'Jugador Uno', 'player_id' => 7, 'team_side' => 'home', 'odds' => 2.0, 'bookmaker' => 'Casa'];
        $home = ['market' => 'result_1x2', 'selection' => 'home', 'line' => null, 'odds' => 2.0, 'bookmaker' => 'Casa'];
        $picks = collect([$line, $player, $home])->map(fn ($leg) => FootballPick::factory()->for($analysis)->create([
            ...collect($leg)->only(['market', 'selection', 'line', 'odds', 'bookmaker'])->all(),
            'legs' => [$leg], 'fingerprint' => hash('sha256', $leg['market']),
        ]));
        $fresh = now()->subMinute()->toIso8601String();
        app(OddsHistoryService::class)->record($fixture, [
            [...$line, 'line' => 3.5, 'observed_at' => now()->subHours(4)->toIso8601String()],
            [...$player, 'player_id' => 99, 'observed_at' => $fresh],
            [...$home, 'observed_at' => $fresh], [...$home, 'odds' => 2.2, 'observed_at' => $fresh],
        ], now()->toIso8601String());

        $review = app(FootballRecommendationReviewService::class)->review($fixture, $analysis->fresh('picks'));
        $this->assertSame('unknown', $review['picks'][$picks[0]->id]['status']);
        $this->assertNull($review['picks'][$picks[0]->id]['legs'][0]['current_offer']);
        $this->assertSame('market_unavailable', $review['picks'][$picks[1]->id]['status']);
        $this->assertSame('unknown', $review['picks'][$picks[2]->id]['status']);
        Http::assertNothingSent();
    }

    private function seedGoalHistory(FootballFixture $fixture): void
    {
        $rows = [];
        $home = $fixture->homeTeam->external_id;
        $away = $fixture->awayTeam->external_id;
        foreach (range(1, 120) as $index) {
            $rows[] = [
                'external_id' => 10000 + $index, 'season' => now()->year - 1,
                'home_team_external_id' => $index % 2 === 0 ? $home : 20000 + $index,
                'away_team_external_id' => $index % 2 === 0 ? 20000 + $index : $away,
                'kickoff_at' => now()->subDays($index + 1), 'home_goals' => 2, 'away_goals' => 1, 'imported_at' => now(),
            ];
        }
        DB::table('football_goal_results')->insert($rows);
    }
}
