<?php

namespace App\Services;

use App\Jobs\FinalizeNflGame;
use App\Models\FootballFixture;
use App\Models\NflGame;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublicMatchRefreshService
{
    public function __construct(private ProviderClient $providers) {}

    public function queue(NflGame|FootballFixture $match, ShouldQueue $job, bool $manual = false): ?string
    {
        $provider = $match instanceof NflGame ? 'sports' : 'football';
        $key = config('pixelstats.cache_namespace').':public-refresh:'.$provider.':'.$match->id;

        $message = DB::transaction(function () use ($match, $job, $manual, $provider, $key): ?string {
            $current = $match->newQuery()->lockForUpdate()->findOrFail($match->id);
            if ($current->finalized_at !== null) {
                return 'El partido ya está archivado.';
            }
            if (in_array($current->detail_status, ['queued', 'loading'], true) && $current->updated_at->gt(now()->subMinutes(10))) {
                return 'Ya hay una actualización en curso para este partido.';
            }

            $closing = $job instanceof FinalizeNflGame || ($current instanceof FootballFixture
                && ($current->isFinal() || (! $current->isPregame() && $current->kickoff_at->lte(now()->subHours(3)))));
            if ($closing && ($current->kickoff_at->isFuture() || $current->kickoff_at->lt(now()->subDays(8))
                    || in_array($current->status, ['PST', 'POST', 'AWD', 'WO'], true))) {
                return 'El partido requiere una revisión desde la administración.';
            }
            if ($closing && ($current instanceof NflGame
                    ? $current->final_sync_attempted_at?->gt(now()->subMinutes(30))
                    : $current->next_refresh_at?->isFuture())) {
                return 'El cierre ya se solicitó recientemente.';
            }
            if (! $this->providers->sportsQuotaAvailable($provider, $closing ? 'closing' : 'detail')) {
                return 'La actualización se pospuso para proteger la cuota del proveedor. Puedes consultar los datos guardados.';
            }

            $manualMinutes = (int) config('pixelstats.public_refresh_minutes');
            $sharedMinutes = $closing ? 30 : max(5, (int) config('pixelstats.detail_view_minutes'));
            if ($manual && ! $closing && $current->detail_updated_at?->gt(now()->subMinutes($sharedMinutes))) {
                return 'Los datos del partido se consultaron recientemente.';
            }
            if (($manual && Cache::has($key.':manual')) || ! Cache::add($key, true, now()->addMinutes($sharedMinutes))) {
                return 'El partido se actualizó recientemente. Vuelve a intentarlo más tarde.';
            }
            if ($manual) {
                Cache::put($key.':manual', true, now()->addMinutes($manualMinutes));
            }

            $current->update(['detail_requested_at' => now(), 'detail_status' => 'queued']);

            return null;
        }, 3);

        if ($message !== null) {
            return $message;
        }

        try {
            dispatch($job);
        } catch (Throwable $exception) {
            $match->newQuery()->whereKey($match->id)->whereNull('finalized_at')->where('detail_status', 'queued')->update(['detail_status' => 'error']);
            report($exception);

            return 'No se pudo programar la actualización.';
        }

        return null;
    }
}
