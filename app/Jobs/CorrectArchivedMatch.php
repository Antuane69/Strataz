<?php

namespace App\Jobs;

use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\ArchivedMatchCorrectionService;
use App\Services\PlatformMonitor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

class CorrectArchivedMatch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 240;

    public int $tries = 1;

    public function __construct(public string $league, public int $matchId, public int $actorId)
    {
        $this->onConnection(config('pixelstats.queue_connection'));
        $this->onQueue($league === 'football' ? 'pixelstats-football' : 'pixelstats');
    }

    public function uniqueId(): string
    {
        return $this->league.'|'.$this->matchId;
    }

    public function handle(ArchivedMatchCorrectionService $corrections, PlatformMonitor $monitor): void
    {
        $key = $this->league === 'football' ? config('pixelstats.cache_namespace').':football:prepare:' : config('pixelstats.cache_namespace').':prepare:';
        $lock = Cache::lock($key.$this->matchId, 300);
        if (! $lock->get()) {
            $monitor->record('admin', $this->league, 'correct_archive', 'skipped', 'El partido ya tiene una operación en curso.', matchId: $this->matchId, actorId: $this->actorId);

            return;
        }
        try {
            $match = $this->league === 'football'
                ? FootballFixture::where('league_id', config('pixelstats.football.league'))->find($this->matchId)
                : NflGame::find($this->matchId);
            $status = $match === null ? 'partial' : $corrections->correct($match, $this->actorId);
            $monitor->record('admin', $this->league, 'correct_archive', $status, match ($status) {
                'success' => 'Corrección oficial confirmada, archivo versionado y liquidaciones reevaluadas.',
                'skipped' => 'Los datos oficiales coinciden con el archivo actual.',
                default => 'No se pudieron confirmar datos finales completos para la corrección.',
            }, matchId: $this->matchId, actorId: $this->actorId);
        } finally {
            $lock->release();
        }
    }

    public function failed(?\Throwable $exception): void
    {
        app(PlatformMonitor::class)->record('admin', $this->league, 'correct_archive', 'error', 'La corrección del archivo final no pudo completarse.', matchId: $this->matchId, actorId: $this->actorId);
    }
}
