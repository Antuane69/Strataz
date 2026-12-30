<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FootballAnalysis extends Model
{
    use HasFactory;

    protected $fillable = ['football_fixture_id', 'model', 'input_snapshot', 'sources', 'content', 'generated_at'];

    protected function casts(): array
    {
        return ['input_snapshot' => 'array', 'sources' => 'array', 'content' => 'array', 'generated_at' => 'immutable_datetime'];
    }

    public function footballFixture(): BelongsTo
    {
        return $this->belongsTo(FootballFixture::class);
    }

    public function picks(): HasMany
    {
        return $this->hasMany(FootballPick::class);
    }
}
