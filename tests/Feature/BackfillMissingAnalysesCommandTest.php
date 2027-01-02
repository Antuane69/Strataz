<?php

namespace Tests\Feature;

use App\Models\GameAnalysis;
use App\Models\GamePick;
use App\Models\NflGame;
use App\Services\PickSettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BackfillMissingAnalysesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_settles_pregame_picks_for_finished_games_idempotently(): void
    {
        $kickoff = now()->subHours(3);
        $game = NflGame::factory()->create([
            'kickoff_at' => $kickoff,
            'status' => 'FT',
            'scores' => ['home' => ['total' => 27], 'away' => ['total' => 20]],
            'finalized_at' => now(),
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create([
            'generated_at' => $kickoff->subHour(),
            'content' => ['mode' => 'pregame'],
        ]);
        $pick = GamePick::factory()->for($analysis)->create();

        $this->artisan('pixelstats:backfill-analyses --sport=nfl --days=3')
            ->expectsOutputToContain('NFL: 1 partidos pendientes.')
            ->assertSuccessful();

        $this->assertSame('won', $pick->refresh()->result);
        $this->assertNotNull($pick->settled_at);

        $this->artisan('pixelstats:backfill-analyses --sport=nfl --days=3')
            ->expectsOutputToContain('NFL: 0 partidos pendientes.')
            ->assertSuccessful();
        $this->assertSame('won', $pick->refresh()->result);
    }

    public function test_dry_run_reports_missing_analyses_without_mutating_matches(): void
    {
        $game = NflGame::factory()->create(['kickoff_at' => now()->addHours(4)]);

        $this->artisan('pixelstats:backfill-analyses --sport=nfl --days=3 --dry-run')
            ->expectsOutputToContain('NFL: 1 partidos pendientes.')
            ->expectsOutputToContain('no se consultaron proveedores')
            ->assertSuccessful();

        $this->assertDatabaseCount('game_analyses', 0);
        $this->assertNull($game->refresh()->detail_requested_at);
    }

    public function test_it_records_retrospective_pick_results_and_counts_them_in_development_history(): void
    {
        $kickoff = now()->subHours(3);
        $game = NflGame::factory()->create([
            'kickoff_at' => $kickoff,
            'status' => 'FT',
            'scores' => ['home' => ['total' => 20], 'away' => ['total' => 27]],
            'finalized_at' => now(),
        ]);
        $analysis = GameAnalysis::factory()->for($game)->create([
            'generated_at' => now(),
            'content' => ['mode' => 'retrospective'],
        ]);
        $pick = GamePick::factory()->for($analysis)->create(['result' => 'retrospective']);

        $this->artisan('pixelstats:backfill-analyses --sport=nfl --days=3')->assertSuccessful();

        $this->assertSame('lost', $pick->refresh()->result);
        $this->assertNotNull($pick->settled_at);
        $summary = app(PickSettlementService::class)->summary()['all'];
        $this->assertSame(1, $summary['total']);
        $this->assertSame(1, $summary['lost']);
        $this->assertSame(1, $summary['retrospective']);
        $this->assertSame(0, $summary['pregame']);
    }
}
