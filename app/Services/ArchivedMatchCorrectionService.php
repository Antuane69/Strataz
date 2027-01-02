<?php

namespace App\Services;

use App\Models\FootballFixture;
use App\Models\NflGame;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ArchivedMatchCorrectionService
{
    public function __construct(
        private NflDataService $nflData,
        private FootballDataService $footballData,
        private PickSettlementService $nfl,
        private FootballSettlementService $football,
        private PostMatchReviewService $reviews,
    ) {}

    public function correct(NflGame|FootballFixture $match, int $actorId): string
    {
        if ($match->finalized_at === null || $match->final_snapshot === null || ! $match->isFinal()) {
            return 'partial';
        }

        $result = $match instanceof NflGame
            ? $this->nflData->finalData($match, correction: true)
            : $this->footballData->refresh($match, force: true, correction: true);
        $snapshot = $result['snapshot'];
        if ($snapshot === null) {
            return 'partial';
        }

        return Cache::lock(config('pixelstats.cache_namespace').':archive-correction:apply', 300)->block(30, fn (): string => DB::transaction(function () use ($match, $snapshot, $result, $actorId): string {
            $current = $match->newQuery()->lockForUpdate()->findOrFail($match->id);
            if ($current->final_snapshot !== $match->final_snapshot || $current->finalized_at === null) {
                return 'partial';
            }
            $nfl = $current instanceof NflGame;
            $row = $snapshot[$nfl ? 'game' : 'fixture'];
            $status = data_get($row, $nfl ? 'game.status.short' : 'fixture.status.short');
            $scores = $nfl ? ($row['scores'] ?? null) : [
                'home' => ['total' => data_get($row, 'score.fulltime.home')],
                'away' => ['total' => data_get($row, 'score.fulltime.away')],
            ];
            if (in_array($status, ['FT', 'AOT'], true)) {
                foreach (['home', 'away'] as $side) {
                    $score = data_get($scores, $side.'.total');
                    if (! is_numeric($score) || $score < 0 || floor((float) $score) != $score) {
                        return 'partial';
                    }
                }
            }

            if ($this->canonical($this->officialData($current->final_snapshot, $nfl)) === $this->canonical($this->officialData($snapshot, $nfl))
                && $this->canonical($current->scores) === $this->canonical($scores) && $current->status === $status) {
                return 'skipped';
            }

            $league = OddsHistoryService::league($current);
            $history = DB::table('match_archive_corrections')->where('league', $league)->where('match_id', $current->id);
            $confirmedAt = CarbonImmutable::parse($snapshot['confirmed_at'])->utc();
            DB::table('match_archive_corrections')->insert([
                'league' => $league, 'match_id' => $current->id, 'version' => (int) ($history->max('version') ?? 1) + 1,
                'actor_id' => $actorId, 'previous_snapshot' => json_encode($current->final_snapshot, JSON_THROW_ON_ERROR),
                'corrected_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'previous_detail' => json_encode($current->detail, JSON_THROW_ON_ERROR), 'confirmed_at' => $confirmedAt,
            ]);

            $current->update([
                'status' => $status, 'status_label' => data_get($row, $nfl ? 'game.status.long' : 'fixture.status.long'),
                'scores' => $scores, 'final_snapshot' => $snapshot, 'detail' => $result['detail'],
                'detail_status' => 'ready', 'calendar_updated_at' => $confirmedAt, 'detail_updated_at' => now(),
                'post_match_review' => null, 'post_match_reviewed_at' => null,
                ...($nfl ? ['final_sync_status' => 'ready', 'final_sync_attempted_at' => now()] : []),
            ]);
            if ($current instanceof NflGame) {
                $this->nfl->settle($current, includeRetrospective: true, correction: true);
            } else {
                $this->football->settle($current, includeRetrospective: true, correction: true);
            }
            $this->reviews->refresh($current);

            return 'success';
        }, 3));
    }

    private function officialData(array $snapshot, bool $nfl): array
    {
        if ($nfl) {
            return [
                'status' => data_get($snapshot, 'game.game.status.short'),
                'scores' => data_get($snapshot, 'game.scores'),
                'statistics' => $snapshot['statistics'] ?? [],
                'events' => $snapshot['events'] ?? [],
                'players' => data_get($snapshot, 'detail.player_stats', []),
                'display_stats' => data_get($snapshot, 'detail.game_stats', []),
                'scoring' => data_get($snapshot, 'detail.scoring', []),
            ];
        }

        return [...collect($snapshot['fixture'] ?? [])->only(['score', 'goals', 'statistics', 'events', 'lineups', 'players'])->all(),
            'display_stats' => data_get($snapshot, 'detail.game_stats', [])];
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_float($value) && floor($value) === $value ? (int) $value : $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map($this->canonical(...), $value);
    }
}
