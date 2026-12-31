<?php

namespace App\Console\Commands;

use App\Jobs\PrepareFootballFixture;
use App\Models\FootballFixture;
use App\Services\FootballDataService;
use App\Services\PlatformMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('strataz:sync-football')]
#[Description('Sincroniza los partidos de Premier League y programa su cierre')]
class SyncFootballFixtures extends Command
{
    public function handle(FootballDataService $data): int
    {
        $started = hrtime(true);
        $failed = 0;
        foreach ([-1, 0, 1] as $offset) {
            $date = now('UTC')->addDays($offset)->toDateString();
            $result = $data->syncDate($date);
            $failed += (int) ($result['error'] !== null);
            $this->line($date.': '.($result['error'] ?? 'Calendario actualizado.'));
        }
        app(PlatformMonitor::class)->calendar('football', 'sync', 3, $failed, $started);
        FootballFixture::whereNull('finalized_at')
            ->where(function ($query): void {
                $query->where('kickoff_at', '>=', now()->subDays(8))->orWhereHas('analyses.picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved']));
            })->where(function ($query): void {
                $query->whereNull('next_refresh_at')->orWhere('next_refresh_at', '<=', now());
            })->where(function ($query): void {
                $query->whereIn('status', ['FT', 'CANC'])
                    ->orWhere(fn ($due) => $due->where('kickoff_at', '<=', now()->subHours(3))->whereNotIn('status', ['PST', 'AWD', 'WO']))
                    ->orWhere(fn ($viewed) => $viewed->whereNotNull('detail_requested_at')->whereNotIn('status', ['PST', 'AWD', 'WO']));
            })->chunkById(50, function ($fixtures): void {
                foreach ($fixtures as $fixture) {
                    PrepareFootballFixture::dispatch($fixture->id);
                }
            });
        FootballFixture::query()->whereNull('finalized_at')->where('kickoff_at', '>', now())
            ->where('kickoff_at', '<=', now()->addHours(24))->whereIn('status', ['NS', 'TBD'])
            ->whereDoesntHave('analyses')->chunkById(50, function ($fixtures): void {
                foreach ($fixtures as $fixture) {
                    $fixture->update(['detail_requested_at' => $fixture->detail_requested_at ?? now(), 'next_refresh_at' => null]);
                    PrepareFootballFixture::dispatch($fixture->id);
                }
            });

        return self::SUCCESS;
    }
}
