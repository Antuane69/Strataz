<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Services\FootballAnalysisService;
use App\Services\FootballDataService;
use App\Services\FootballSettlementService;
use App\Services\PostMatchReviewService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PrepareFootballFixture implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public int $fixtureId, public bool $force = false)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue('pixelstats-football');
    }

    public function uniqueId(): string
    {
        return (string) $this->fixtureId;
    }

    public function handle(FootballDataService $data, FootballAnalysisService $analyses, FootballSettlementService $settlements): void
    {
        $lock = Cache::lock(config('pixelstats.cache_namespace').':football:prepare:'.$this->fixtureId, 270);
        if (! $lock->get()) {
            return;
        }
        try {
            $fixture = FootballFixture::find($this->fixtureId);
            if (! $fixture || $fixture->finalized_at !== null) {
                return;
            }
            $fixture->update(['detail_status' => 'loading']);
            $result = $data->refresh($fixture, $this->force);
            DB::transaction(function () use ($fixture, $result, $settlements): void {
                $current = FootballFixture::whereKey($fixture->id)->lockForUpdate()->firstOrFail();
                if ($current->finalized_at !== null) {
                    return;
                }
                $snapshot = $result['snapshot'];
                if ($snapshot !== null && ($current->status !== data_get($snapshot, 'fixture.fixture.status.short')
                    || ($current->status === 'FT' && (data_get($current->scores, 'home.total') != data_get($snapshot, 'fixture.score.fulltime.home')
                        || data_get($current->scores, 'away.total') != data_get($snapshot, 'fixture.score.fulltime.away'))))) {
                    $snapshot = null;
                    $result['status'] = 'partial';
                }
                $next = $current->isPregame() ? min(180, max(15, (int) now()->diffInMinutes($current->kickoff_at, false))) : 30;
                if ($snapshot === null && $current->kickoff_at->lt(now()->subDays(2))) {
                    $next = 360;
                }
                $current->update([
                    'detail' => $result['detail'], 'detail_status' => $result['status'], 'detail_updated_at' => now(),
                    'next_refresh_at' => $snapshot ? null : now()->addMinutes($next),
                    ...($snapshot ? ['finalized_at' => now(), 'final_snapshot' => $snapshot] : []),
                ]);
                if ($snapshot) {
                    $settlements->settle($current, includeRetrospective: true);
                }
            }, 3);
            $fixture->refresh();
            if ($fixture->finalized_at !== null) {
                app(PostMatchReviewService::class)->refresh($fixture);
            }
            if ($fixture->isPregame() && $fixture->detail_requested_at !== null && $result['status'] !== 'error') {
                try {
                    $analyses->generate($fixture, $result['detail']);
                } catch (RuntimeException $exception) {
                    Log::warning('No se publicó el análisis de fútbol.', ['fixture_id' => $fixture->id, 'reason' => $exception->getMessage()]);
                    $fixture->update(['detail_status' => 'partial', 'next_refresh_at' => now()->addMinutes(30)]);
                }
            }
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        FootballFixture::whereKey($this->fixtureId)->whereNull('finalized_at')->update(['detail_status' => 'error', 'next_refresh_at' => now()->addMinutes(30)]);
    }
}
