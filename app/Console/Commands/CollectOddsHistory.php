<?php

namespace App\Console\Commands;

use App\Jobs\CaptureMatchOdds;
use App\Models\FootballFixture;
use App\Models\NflGame;
use App\Services\OddsHistoryService;
use App\Services\ProviderClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('strataz:odds-history {--league=all : nfl, football o all} {--backfill : Recuperar observaciones guardadas localmente} {--recover : Consultar cuotas prepartido históricas de encuentros recientes} {--sync : Ejecutar las capturas programadas de forma síncrona}')]
#[Description('Conserva las cuotas por casa de apuestas y captura una referencia cerca del inicio')]
class CollectOddsHistory extends Command
{
    public function handle(OddsHistoryService $history, ProviderClient $providers): int
    {
        $league = $this->option('league');
        if (! in_array($league, ['all', 'nfl', 'football'], true)) {
            $this->error('Liga inválida.');

            return self::FAILURE;
        }

        foreach ($league === 'all' ? ['nfl', 'football'] : [$league] as $sport) {
            if ($this->option('backfill')) {
                $count = $this->backfill($history, $sport);
                $this->info($sport.': '.$count.' observaciones locales recuperadas.');
            }
            if ($this->option('recover')) {
                $this->recover($history, $providers, $sport, 7, true);
            }
            if (! $this->option('backfill') && ! $this->option('recover')) {
                $this->scheduleCaptures($history, $providers, $sport);
                $this->recover($history, $providers, $sport, 1, false);
            }
        }

        return self::SUCCESS;
    }

    private function matches(string $sport): Builder
    {
        return $sport === 'nfl' ? NflGame::query() : FootballFixture::where('league_id', config('strataz.football.league'));
    }

    private function backfill(OddsHistoryService $history, string $sport): int
    {
        $count = 0;
        $this->matches($sport)->with('analyses.picks')->chunkById(30, function ($games) use ($history, &$count): void {
            foreach ($games as $match) {
                foreach ([$match->detail, $match->final_snapshot['detail'] ?? null] as $detail) {
                    $received = data_get($detail, 'updates.odds');
                    if (is_string($received)) {
                        $count += $history->record($match, [...data_get($detail, 'odds.markets', []), ...data_get($detail, 'odds.player', [])], $received, 'saved');
                    }
                }
                foreach ($match->analyses as $analysis) {
                    $quotes = data_get($analysis->input_snapshot, 'available_markets', []);
                    foreach ($analysis->picks as $pick) {
                        if ($pick->type === 'individual') {
                            $quotes[] = [...$pick->only(['market', 'selection', 'line', 'odds', 'bookmaker']), ...($pick->legs[0] ?? [])];
                        } else {
                            $quotes = [...$quotes, ...($pick->legs ?? [])];
                        }
                    }
                    $count += $history->record($match, $quotes, $analysis->generated_at->toIso8601String(), 'analysis', data_get($analysis->input_snapshot, 'match.kickoff_at'));
                }
            }
        });

        return $count;
    }

    private function scheduleCaptures(OddsHistoryService $history, ProviderClient $providers, string $sport): void
    {
        $minutes = $sport === 'nfl' ? 360 : 180;
        $this->matches($sport)->whereNull('finalized_at')->whereIn('status', ['NS', 'TBD'])
            ->where('kickoff_at', '>', now())->where('kickoff_at', '<=', now()->addDays($sport === 'nfl' ? 7 : 2))
            ->where(fn ($query) => $query->where('kickoff_at', '<=', now()->addDay())->orWhereNotNull('detail_requested_at'))
            ->orderBy('kickoff_at')->get()->each(function ($match) use ($history, $providers, $sport, $minutes): void {
                if (! $this->hasQuota($providers, $sport)) {
                    return;
                }
                $closing = $match->kickoff_at->lte(now()->addMinutes(30));
                $cutoff = $closing ? $match->kickoff_at->subMinutes(30) : now()->subMinutes($minutes);
                if ($history->captures($match)->where('origin', 'provider')->where('received_at', '>=', $cutoff->utc())->where('received_at', '<', $match->kickoff_at->utc())->where('offer_count', '>', 0)->exists()) {
                    return;
                }

                $this->dispatchCapture($sport, $match->id, $closing, false);
            });
    }

    private function recover(OddsHistoryService $history, ProviderClient $providers, string $sport, int $days, bool $manual): void
    {
        $query = $this->matches($sport)->where('kickoff_at', '<=', now())->where('kickoff_at', '>=', $manual ? now()->subDays($days) : now()->subHours(2))
            ->whereNotIn('status', ['NS', 'TBD', 'CANC', 'ABD', 'PST', 'POST', 'AWD', 'WO'])->orderByDesc('kickoff_at');
        foreach ($query->get() as $match) {
            if (! $this->hasQuota($providers, $sport)) {
                break;
            }
            $captures = $history->captures($match)->where('origin', 'provider');
            if ((clone $captures)->where('received_at', '>=', $match->kickoff_at->utc())->exists()) {
                continue;
            }
            if (! $manual && (clone $captures)->whereBetween('received_at', [$match->kickoff_at->subMinutes(OddsHistoryService::CLOSING_WINDOW_MINUTES)->utc(), $match->kickoff_at->utc()])
                ->where('last_source_at', '>=', $match->kickoff_at->subHours($sport === 'nfl' ? 6 : 3)->utc())->exists()) {
                continue;
            }
            $this->dispatchCapture($sport, $match->id, true, true, $manual);
        }
    }

    private function hasQuota(ProviderClient $providers, string $sport): bool
    {
        $quota = $providers->quotaSnapshot($sport === 'nfl' ? 'sports' : 'football');

        return $quota['configured'] && $quota['remaining'] > 0;
    }

    private function dispatchCapture(string $sport, int $id, bool $closing, bool $recover, bool $manual = false): void
    {
        if ($manual || $this->option('sync')) {
            CaptureMatchOdds::dispatchSync($sport, $id, $closing, $recover);
        } else {
            CaptureMatchOdds::dispatch($sport, $id, $closing, $recover);
        }
    }
}
