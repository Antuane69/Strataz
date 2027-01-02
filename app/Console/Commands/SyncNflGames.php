<?php

namespace App\Console\Commands;

use App\Jobs\FinalizeNflGame;
use App\Jobs\PrepareNflGame;
use App\Models\NflGame;
use App\Services\CustomParlayMarketDataService;
use App\Services\NflDataService;
use App\Services\PlatformMonitor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelstats:sync {--season= : Importar temporada histórica disponible} {--game= : Preparar el detalle de un ID interno de partido}')]
#[Description('Sincroniza calendario NFL y programa los detalles solicitados')]
class SyncNflGames extends Command
{
    protected $aliases = ['strataz:sync'];

    public function handle(NflDataService $data): int
    {
        if ($season = $this->option('season')) {
            if (! ctype_digit((string) $season) || (int) $season < 2010 || (int) $season > now()->year) {
                $this->error('Temporada no válida.');

                return self::FAILURE;
            }

            $result = $data->syncSeason((int) $season);
            if ($result['error']) {
                $this->warn($result['error']);

                return self::FAILURE;
            }
            $this->info('Partidos históricos recibidos: '.$result['count']);
        } else {
            $started = hrtime(true);
            $failed = 0;
            $offsets = range(-1, (int) config('pixelstats.sports.date_window'));
            foreach ($offsets as $offset) {
                $date = now('UTC')->addDays($offset)->toDateString();
                $result = $data->syncDate($date, scheduled: true);
                $failed += (int) ($result['error'] !== null);
                $this->line($date.': '.($result['error'] ?? 'Calendario actualizado.'));
            }
            app(PlatformMonitor::class)->calendar('nfl', 'sync', count($offsets), $failed, $started);
        }

        if ($id = $this->option('game')) {
            $game = NflGame::find($id);
            if (! $game) {
                $this->error('Partido no encontrado.');

                return self::FAILURE;
            }

            if ($game->finalized_at === null) {
                $game->update(['detail_requested_at' => now(), 'next_refresh_at' => null, 'detail_status' => 'queued']);
                if ($game->isFinal()) {
                    FinalizeNflGame::dispatch($game->id);
                } else {
                    PrepareNflGame::dispatch($game->id);
                }
            }
        }

        NflGame::whereNotNull('detail_requested_at')
            ->whereNull('finalized_at')->whereNotIn('status', ['FT', 'AOT', 'CANC', 'ABD'])
            ->where('kickoff_at', '>', now()->subHours(8))
            ->where(function ($query): void {
                $query->where('next_refresh_at', '<=', now())->orWhere(function ($pending): void {
                    $pending->whereNull('next_refresh_at')->whereNotIn('status', ['FT', 'AOT', 'CANC', 'ABD']);
                })->orWhere(function ($changed): void {
                    $changed->whereIn('status', ['Q1', 'Q2', 'HT', 'Q3', 'Q4', 'OT', 'BT', 'LIVE', 'FT', 'AOT'])
                        ->whereColumn('calendar_updated_at', '>', 'detail_updated_at');
                });
            })->chunkById(50, function ($games): void {
                foreach ($games as $game) {
                    if ($game->next_refresh_at?->isFuture() && ! $game->requiresScoringSync() && ! $game->requiresDetailUpgrade()) {
                        continue;
                    }

                    PrepareNflGame::dispatch($game->id);
                }
            });

        NflGame::whereNull('finalized_at')->where('kickoff_at', '<=', now())
            ->where(function ($query): void {
                $query->whereIn('status', ['FT', 'AOT', 'CANC', 'ABD'])
                    ->orWhere('kickoff_at', '<=', now()->subHours(8));
            })->where(function ($query): void {
                $query->where('kickoff_at', '>=', now()->subDays(8))
                    ->orWhereHas('analyses.picks', fn ($picks) => $picks->whereIn('result', ['pending', 'unresolved']))
                    ->orWhereIn('id', app(CustomParlayMarketDataService::class)->pendingMatches('nfl')->select('matches.match_id'));
            })->where(function ($query): void {
                $query->whereNull('final_sync_attempted_at')->orWhere('final_sync_attempted_at', '<=', now()->subMinutes(30));
            })->where(function ($query): void {
                $query->where('kickoff_at', '>=', now()->subDays(2))->orWhereNull('final_sync_attempted_at')->orWhere('final_sync_attempted_at', '<=', now()->subHours(6));
            })->chunkById(100, function ($games): void {
                foreach ($games as $game) {
                    FinalizeNflGame::dispatch($game->id);
                }
            });

        NflGame::query()->whereNull('finalized_at')->where('kickoff_at', '>', now())
            ->where('kickoff_at', '<=', now()->addHours(24))->whereIn('status', ['NS', 'TBD'])
            ->whereDoesntHave('analyses')->chunkById(50, function ($games): void {
                foreach ($games as $game) {
                    $game->update(['detail_requested_at' => $game->detail_requested_at ?? now(), 'next_refresh_at' => null]);
                    PrepareNflGame::dispatch($game->id);
                }
            });

        app(CustomParlayMarketDataService::class)->schedule('nfl');
        $this->info('Partidos NFL guardados: '.NflGame::count());

        return self::SUCCESS;
    }
}
