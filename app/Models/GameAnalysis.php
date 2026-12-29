<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GameAnalysis extends Model
{
    use HasFactory;

    protected $fillable = ['nfl_game_id', 'model', 'input_snapshot', 'sources', 'content', 'generated_at'];

    protected function casts(): array
    {
        return [
            'input_snapshot' => 'array', 'sources' => 'array', 'content' => 'array',
            'generated_at' => 'immutable_datetime',
        ];
    }

    public function nflGame(): BelongsTo
    {
        return $this->belongsTo(NflGame::class);
    }

    public function picks(): HasMany
    {
        return $this->hasMany(GamePick::class);
    }
}
