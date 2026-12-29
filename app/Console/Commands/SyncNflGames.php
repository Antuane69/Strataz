<?php

namespace App\Console\Commands;

use App\Jobs\PrepareNflGame;
use App\Models\NflGame;
use App\Services\NflDataService;
use App\Services\PickSettlementService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('strataz:sync {--season= : Importar temporada histórica disponible} {--game= : Preparar el detalle de un ID interno de partido}')]
#[Description('Sincroniza calendario NFL y programa los detalles solicitados')]
class SyncNflGames extends Command
{
    public function handle(NflDataService $data, PickSettlementService $settlements): int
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
            foreach (range(-1, (int) config('strataz.sports.date_window')) as $offset) {
                $date = now('UTC')->addDays($offset)->toDateString();
                $result = $data->syncDate($date);
                $this->line($date.': '.($result['error'] ?? 'Calendario actualizado.'));
            }
        }

        if ($id = $this->option('game')) {
            $game = NflGame::find($id);
            if (! $game) {
                $this->error('Partido no encontrado.');

                return self::FAILURE;
            }

            $game->update(['detail_requested_at' => now(), 'next_refresh_at' => null, 'detail_status' => 'queued']);
            PrepareNflGame::dispatch($game->id);
        }

        NflGame::whereNotNull('detail_requested_at')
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

        NflGame::whereIn('status', ['FT', 'AOT', 'CANC', 'ABD'])->whereHas('analyses')->chunkById(100, function ($games) use ($settlements): void {
            foreach ($games as $game) {
                $settlements->settle($game);
            }
        });

        $this->info('Partidos NFL guardados: '.NflGame::count());

        return self::SUCCESS;
    }
}
