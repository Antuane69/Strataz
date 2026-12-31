<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FootballFixture extends Model
{
    use HasFactory;

    protected $fillable = [
        'external_id', 'league_id', 'season', 'home_team_id', 'away_team_id', 'kickoff_at',
        'week', 'status', 'status_label', 'venue', 'city', 'scores', 'detail', 'final_snapshot',
        'calendar_updated_at', 'detail_updated_at', 'detail_requested_at', 'next_refresh_at', 'finalized_at', 'detail_status',
        'post_match_review', 'post_match_reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'immutable_datetime', 'calendar_updated_at' => 'immutable_datetime',
            'detail_updated_at' => 'immutable_datetime', 'detail_requested_at' => 'immutable_datetime',
            'next_refresh_at' => 'immutable_datetime', 'finalized_at' => 'immutable_datetime',
            'post_match_review' => 'array', 'post_match_reviewed_at' => 'immutable_datetime',
            'scores' => 'array', 'detail' => 'array', 'final_snapshot' => 'array',
        ];
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(FootballTeam::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(FootballTeam::class, 'away_team_id');
    }

    public function analyses(): HasMany
    {
        return $this->hasMany(FootballAnalysis::class);
    }

    public function latestAnalysis(): HasOne
    {
        return $this->hasOne(FootballAnalysis::class)->latestOfMany();
    }

    public function isPregame(): bool
    {
        return in_array($this->status, ['NS', 'TBD'], true) && $this->kickoff_at->isFuture();
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['FT', 'CANC'], true);
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['1H', 'HT', '2H', 'LIVE', 'INT', 'SUSP'], true);
    }
}
