<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class NflGame extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id', 'home_team_id', 'away_team_id', 'season', 'stage', 'week',
        'kickoff_at', 'status', 'status_label', 'venue', 'city', 'scores',
        'calendar_updated_at', 'detail', 'detail_updated_at', 'detail_requested_at',
        'next_refresh_at', 'detail_status', 'final_sync_status', 'final_sync_attempted_at', 'finalized_at', 'final_snapshot',
        'post_match_review', 'post_match_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'immutable_datetime', 'calendar_updated_at' => 'immutable_datetime',
            'detail_updated_at' => 'immutable_datetime', 'detail_requested_at' => 'immutable_datetime',
            'next_refresh_at' => 'immutable_datetime', 'scores' => 'array', 'detail' => 'array',
            'final_sync_attempted_at' => 'immutable_datetime', 'finalized_at' => 'immutable_datetime', 'final_snapshot' => 'array',
            'post_match_review' => 'array', 'post_match_reviewed_at' => 'immutable_datetime',
        ];
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(NflTeam::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(NflTeam::class, 'away_team_id');
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(GameAnalysis::class);
    }

    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(GameAnalysis::class)->latestOfMany();
    }

    public function isPregame(): bool
    {
        return in_array($this->status, ['NS', 'TBD'], true) && $this->kickoff_at->isFuture();
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['FT', 'AOT', 'CANC', 'ABD'], true);
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['Q1', 'Q2', 'HT', 'Q3', 'Q4', 'OT', 'BT', 'LIVE'], true);
    }

    public function requiresDetailUpgrade(): bool
    {
        return $this->detail !== null && (int) data_get($this->detail, 'schema_version', 0) < ($this->isPregame() ? 5 : 3);
    }

    /** @return array{home: int, away: int}|null */
    public function scoringScore(): ?array
    {
        $score = data_get($this->detail, 'scoring_score');
        if (is_array($score) && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null)) {
            return ['home' => (int) $score['home'], 'away' => (int) $score['away']];
        }

        // Previously stored events were grouped by team rather than chronological order.
        $score = collect([...(array) data_get($this->detail, 'scoring.home', []), ...(array) data_get($this->detail, 'scoring.away', [])])
            ->pluck('score')->filter(fn ($score): bool => is_array($score) && is_numeric($score['home'] ?? null) && is_numeric($score['away'] ?? null))
            ->sortByDesc(fn (array $score): int => (int) $score['home'] + (int) $score['away'])->first();

        return $score ? ['home' => (int) $score['home'], 'away' => (int) $score['away']] : null;
    }

    public function displayScores(): ?array
    {
        if (! $this->isLive()) {
            return $this->scores;
        }

        $score = $this->scoringScore();
        $scoringAt = data_get($this->detail, 'updates.scoring');

        if ($score !== null && $scoringAt && CarbonImmutable::parse($scoringAt)->gte($this->calendar_updated_at)
            && $score['home'] >= (int) data_get($this->scores, 'home.total', 0)
            && $score['away'] >= (int) data_get($this->scores, 'away.total', 0)) {
            return ['home' => ['total' => $score['home']], 'away' => ['total' => $score['away']]];
        }

        return $this->scores;
    }

    public function requiresScoringSync(): bool
    {
        $recentFinal = in_array($this->status, ['FT', 'AOT'], true) && $this->kickoff_at->gte(now()->subHours(8));
        if ((! $this->isLive() && ! $recentFinal) || $this->detail_updated_at === null) {
            return false;
        }

        $checkedAt = data_get($this->detail, 'scoring_checked_calendar_at') ?? data_get($this->detail, 'updates.scoring');
        if ($checkedAt && CarbonImmutable::parse($checkedAt)->gte($this->calendar_updated_at)) {
            return false;
        }

        return ! $this->scoringMatchesCalendar();
    }

    public function scoringMatchesCalendar(): bool
    {
        $home = data_get($this->scores, 'home.total');
        $away = data_get($this->scores, 'away.total');
        if (! is_numeric($home) || ! is_numeric($away)) {
            return false;
        }

        $scoring = $this->scoringScore() ?? ['home' => 0, 'away' => 0];

        return $scoring === ['home' => (int) $home, 'away' => (int) $away];
    }
}
