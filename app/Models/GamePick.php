<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GamePick extends Model
{
    use HasFactory;

    protected $fillable = [
        'game_analysis_id', 'type', 'market', 'selection', 'line', 'odds', 'bookmaker',
        'legs', 'reasoning', 'risk', 'source_refs', 'fingerprint', 'result', 'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'line' => 'float', 'odds' => 'float', 'legs' => 'array', 'source_refs' => 'array',
            'settled_at' => 'immutable_datetime',
        ];
    }

    public function gameAnalysis(): BelongsTo
    {
        return $this->belongsTo(GameAnalysis::class);
    }
}
