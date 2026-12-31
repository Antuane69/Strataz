<?php

namespace Tests\Feature;

use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Models\PersonalBet;
use App\Services\MatchAnalysisService;
use App\Services\NflDataService;
use App\Services\NflPlayerMarketService;
use App\Services\NflWeatherService;
use App\Services\PickSettlementService;
use App\Services\ProviderClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NflPlayerWeatherTest extends TestCase
{
    use RefreshDatabase;

    public function test_weather_is_hourly_utc_and_distinguishes_roof_types(): void
    {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        $game = NflGame::factory()->create(['venue' => 'Paycor Stadium', 'kickoff_at' => now()->addHours(4)->addMinutes(15)]);
        $hour = $game->kickoff_at->utc()->startOfHour();
        Http::preventStrayRequests();
        Http::fake(['api.open-meteo.com/*' => Http::response(['hourly' => [
            'time' => [$hour->subHour()->format('Y-m-d\TH:i'), $hour->format('Y-m-d\TH:i')],
            'temperature_2m' => [12, 3], 'wind_speed_10m' => [4, 23], 'wind_gusts_10m' => [6, 38],
            'wind_direction_10m' => [180, 270], 'precipitation_probability' => [0, 65], 'weather_code' => [0, 61],
        ]])]);

        $weather = app(NflWeatherService::class);
        $forecast = $weather->forecast($game);
        $this->assertSame('outdoor', $forecast['roof']);
        $this->assertSame(23.0, $forecast['forecast']['wind_kmh']);
        $this->assertSame(38.0, $forecast['forecast']['wind_gust_kmh']);
        $this->assertSame(65.0, $forecast['forecast']['precipitation_probability']);
        $this->assertSame('fixed', $weather->venue('Ford Field')['roof']);
        $this->assertSame('retractable', $weather->venue('AT&T Stadium')['roof']);
        $this->assertSame('covered_open_sides', $weather->venue('SoFi Stadium')['roof']);
        $this->assertNull($weather->venue('Unknown Stadium'));
        $this->assertSame($forecast, $weather->forecast($game));
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'timezone=UTC'));
        $game->status = 'FT';
        $this->assertNull($weather->forecast($game)['forecast']);
    }

    public function test_player_quotes_are_normalized_used_by_ai_and_preserved_in_public_markets(): void
    {
        $game = NflGame::factory()->create();
        $bets = [
            ['name' => 'Anytime Goal Scorer', 'values' => [['value' => 'Player One', 'odd' => '1.55']]],
            ['name' => 'Multi Touchdown Scorer (2 or More)', 'values' => [['value' => 'Player One', 'odd' => '3.5']]],
            ['name' => 'Player Rushing Yards', 'values' => [['value' => 'Player Two - Over 72.5', 'odd' => '1.7'], ['value' => 'Player Two - Under 72.5', 'odd' => '2.2']]],
            ['name' => 'Away Player Rushing and Receiving Yards', 'values' => [['value' => 'Player Two - Over 84.5', 'odd' => '1.8']]],
            ['name' => 'Player Receptions', 'values' => [['value' => 'Player Three - Over 4.5', 'odd' => '1.8']]],
            ['name' => 'Player Receiving Yards', 'values' => [['value' => 'Player Three - Over 54.5', 'odd' => '1.9']]],
            ['name' => 'Home team will score in both halves', 'values' => [['value' => 'Player One - Over 4.5', 'odd' => '1.9']]],
            ['name' => 'Player Longest Reception', 'values' => [['value' => 'Player One - Over 14.5', 'odd' => '1.9']]],
        ];
        $data = app(NflDataService::class);
        $quotes = $data->odds([['update' => now()->toIso8601String(), 'bookmakers' => [['id' => 1, 'name' => 'Casa', 'bets' => $bets]]]]);
        $players = collect($quotes['player']);
        $this->assertCount(7, $players);
        $this->assertSame(5, $players->pluck('market')->unique()->count());
        $touchdown = $players->firstWhere('market', NflPlayerMarketService::TOUCHDOWNS);
        $rush = $players->firstWhere('market', 'Yardas terrestres');
        $this->assertSame('at_least', $touchdown['selection']);
        $this->assertSame(1.0, $touchdown['line']);
        $this->assertSame('Player One', $touchdown['player_name']);
        $this->assertSame(1, $rush['market_estimate']['bookmakers']);
        $this->assertSame('Recepciones', $players->firstWhere('market', 'Recepciones')['market']);
        $this->assertFalse($players->contains('provider_market', 'Home team will score in both halves'));

        $provider = $this->mock(ProviderClient::class);
        $provider->shouldReceive('search')->andReturn(['data' => [], 'error' => null]);
        $provider->shouldReceive('generate')->once()->withArgs(function (string $instructions, array $context) use ($touchdown, $rush): bool {
            $this->assertContains($touchdown['id'], array_column($context['available_markets'], 'id'));
            $this->assertContains($rush['id'], array_column($context['available_markets'], 'id'));
            $this->assertSame('outdoor', $context['sports_data']['weather']['roof']);

            return true;
        })->andReturn([
            'headline' => 'Análisis', 'summary' => 'Contexto', 'factors' => [], 'risks' => [], 'context' => [], 'comparisons' => [], 'recent_games' => [],
            'picks' => [['candidate_id' => $touchdown['id'], 'reasoning' => 'Participación ofensiva.', 'risk' => 'Variabilidad.', 'source_refs' => ['sports']]],
            'parlay' => ['candidate_ids' => [$touchdown['id'], $rush['id']], 'reasoning' => 'Roles distintos.', 'risk' => 'Cuota conjunta.', 'source_refs' => ['sports']],
        ]);
        $analysis = app(MatchAnalysisService::class)->generate($game, ['odds' => $quotes, 'weather' => ['roof' => 'outdoor', 'forecast' => null]]);
        $this->assertCount(2, $analysis->picks);
        $this->assertSame('Player One', $analysis->picks[0]->legs[0]['player_name']);
        $this->assertSame($rush['id'], $analysis->picks[1]->legs[1]['id']);
        $public = $data->publicDetail(['odds' => $quotes], $analysis->picks->toArray());
        $this->assertSame($touchdown['id'], $public['odds']['player'][0]['id']);
        $this->assertTrue($public['odds']['player'][0]['recommended']);
    }

    public function test_player_market_final_results_settle_individual_parlay_and_portfolio(): void
    {
        $service = app(NflPlayerMarketService::class);
        $stats = $service->statistics([['team' => ['id' => 1], 'groups' => [
            ['name' => 'Rushing', 'players' => [['player' => ['id' => 10, 'name' => 'Player One'], 'statistics' => [['name' => 'yards', 'value' => '64']]]]],
            ['name' => 'Receiving', 'players' => [['player' => ['id' => 10, 'name' => 'Player One'], 'statistics' => [['name' => 'yards', 'value' => '26'], ['name' => 'total receptions', 'value' => '4']]]]],
        ]]]);
        $game = NflGame::factory()->create([
            'status' => 'FT', 'finalized_at' => now(), 'kickoff_at' => now()->subHours(4),
            'scores' => ['home' => ['total' => 28], 'away' => ['total' => 14]],
            'detail' => ['player_stats' => $stats, 'scoring' => ['home' => [['type' => 'TD', 'player' => 'Player One']], 'away' => []]],
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create(['generated_at' => $game->kickoff_at->subHour()]);
        $legs = [
            ['market' => 'Touchdowns por jugadores', 'selection' => 'at_least', 'line' => 1, 'player_name' => 'Player One'],
            ['market' => 'Yardas terrestres + yardas de recepción', 'selection' => 'over', 'line' => 89.5, 'player_name' => 'Player One'],
            ['market' => 'Recepciones', 'selection' => 'over', 'line' => 4, 'player_name' => 'Player One'],
            ['market' => 'Yardas de recepción', 'selection' => 'over', 'line' => 30.5, 'player_name' => 'Player One'],
            ['market' => 'Yardas terrestres', 'selection' => 'under', 'line' => 60.5, 'player_name' => 'Unknown Player'],
        ];
        $picks = collect($legs)->map(fn (array $leg) => GamePick::factory()->for($analysis)->create([...collect($leg)->except('player_name')->all(), 'legs' => [$leg], 'fingerprint' => hash('sha256', $leg['market'])]));
        $parlay = GamePick::factory()->for($analysis)->create(['type' => 'parlay', 'market' => 'parlay', 'legs' => array_slice($legs, 0, 2)]);
        $bet = PersonalBet::factory()->create(['nfl_pick_id' => $picks[0]->id, 'stake_cents' => 10000, 'odds' => '1.80']);

        app(PickSettlementService::class)->settle($game);

        $this->assertSame(['won', 'won', 'push', 'lost', 'unresolved'], $picks->map(fn ($pick) => $pick->refresh()->result)->all());
        $this->assertSame('won', $parlay->refresh()->result);
        $this->assertSame('won', $bet->refresh()->status);
        $this->assertSame(18000, $bet->return_cents);
    }
}
