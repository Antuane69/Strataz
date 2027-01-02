<?php

namespace Tests\Feature;

use App\Models\FootballAnalysis;
use App\Models\FootballFixture;
use App\Models\FootballPick;
use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MatchPickOutcomeTest extends TestCase
{
    use RefreshDatabase;

    public static function sports(): array
    {
        return [
            'NFL' => [NflGame::class, GameAnalysis::class, GamePick::class, 'home', 'public.detalle'],
            'Premier League' => [FootballFixture::class, FootballAnalysis::class, FootballPick::class, 'football.index', 'football.show'],
        ];
    }

    #[DataProvider('sports')]
    public function test_archive_tags_use_the_latest_analysis_and_wait_for_definitive_results(
        string $fixtureModel,
        string $analysisModel,
        string $pickModel,
        string $summaryRoute,
        string $detailRoute,
    ): void {
        $this->travelTo(now('UTC')->startOfDay()->addHours(12));
        config(['pixelstats.sports.key' => 'nfl-test', 'pixelstats.football.key' => 'football-test']);
        Http::preventStrayRequests();
        Http::fake([
            'v1.american-football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []]),
            'v3.football.api-sports.io/*' => Http::response(['errors' => [], 'response' => []]),
        ]);

        $cases = [
            ['all_won', ['won', 'won', 'won', 'won']],
            ['partial', ['won', 'lost', 'push', 'lost']],
            ['all_lost', ['lost', 'lost', 'lost', 'lost']],
            [null, ['won', 'won', 'won', 'unresolved']],
            [null, ['lost', 'lost', 'push', 'void']],
            [null, []],
            ['all_won', ['won', 'won']],
        ];

        $fixtures = [];
        foreach ($cases as $index => [$expected, $results]) {
            $fixture = $fixtureModel::factory()->create([
                'status' => 'FT', 'kickoff_at' => now()->subHours(3 + $index), 'finalized_at' => now(),
                'scores' => ['home' => ['total' => 3], 'away' => ['total' => 1]],
            ]);
            $fixtures[] = $fixture;

            if ($index === 0) {
                $older = $analysisModel::factory()->for($fixture)->create(['generated_at' => now()->subHours(4)]);
                $pickModel::factory()->for($older)->create(['result' => 'lost', 'fingerprint' => 'older-version']);
            }

            $analysis = $analysisModel::factory()->for($fixture)->create([
                'generated_at' => now(), 'content' => ['mode' => 'retrospective', 'headline' => 'Análisis de prueba'],
            ]);
            foreach ($results as $position => $result) {
                $parlay = count($results) === 4 && $position === 3;
                $pickModel::factory()->for($analysis)->create([
                    'type' => $parlay ? 'parlay' : 'individual',
                    'market' => $parlay ? 'parlay' : 'total',
                    'fingerprint' => 'pick-'.$position,
                    'result' => $result,
                    'settled_at' => $result === 'unresolved' ? null : now(),
                ]);
            }
        }

        $notArchived = $fixtureModel::factory()->create([
            'status' => 'FT', 'kickoff_at' => now()->subHour(), 'finalized_at' => null,
        ]);
        $analysis = $analysisModel::factory()->for($notArchived)->create();
        $pickModel::factory()->for($analysis)->create(['result' => 'won', 'settled_at' => now()]);

        $this->get(route($summaryRoute), ['X-PixelStats-Timezone' => 'UTC'])->assertOk()
            ->assertInertia(function (Assert $page) use ($cases, $fixtures, $notArchived): void {
                $page->has('previousMatches', count($cases))
                    ->where('matches.0.id', $notArchived->id)->where('matches.0.pickOutcome', null);
                foreach ($cases as $index => [$expected, $results]) {
                    $page->where('previousMatches.'.$index.'.id', $fixtures[$index]->id);
                    $key = 'previousMatches.'.$index.'.pickOutcome';
                    if ($expected === null) {
                        $page->where($key, null);
                    } else {
                        $page->where($key.'.status', $expected)
                            ->where($key.'.total', count($results))
                            ->where($key.'.won', count(array_filter($results, fn (string $result): bool => $result === 'won')))
                            ->where($key.'.push', count(array_filter($results, fn (string $result): bool => $result === 'push')));
                    }
                }
            });

        $requests = count(Http::recorded());
        $this->get(route($detailRoute, $fixtures[0]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('game.pickOutcome.status', 'all_won')
                ->where('game.pickOutcome.won', 4)
                ->where('game.pickOutcome.total', 4)
                ->has('analysis.picks', 4));
        Http::assertSentCount($requests);
    }
}
