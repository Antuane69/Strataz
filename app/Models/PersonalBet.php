<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PersonalBet extends Model
{
    use HasFactory;

    public const SPORTS = [
        'american_football' => 'Fútbol americano',
        'football' => 'Fútbol',
        'mixed' => 'Multideporte',
        'basketball' => 'Baloncesto',
        'baseball' => 'Béisbol',
        'tennis' => 'Tenis',
        'hockey' => 'Hockey',
        'other' => 'Otro deporte',
    ];

    public const TYPES = ['individual' => 'Individual', 'parlay' => 'Parlay'];

    public const STATUSES = [
        'pending' => 'Pendiente', 'won' => 'Ganada', 'lost' => 'Perdida',
        'void' => 'Anulada', 'cashout' => 'Cobro anticipado',
    ];

    protected $fillable = [
        'client_id', 'bet_date', 'sport', 'type', 'description', 'stake_cents',
        'odds', 'return_cents', 'status', 'settled_date',
        'nfl_pick_id', 'football_pick_id', 'recommendation_snapshot',
        'bet_timezone', 'automatic_settled_at', 'automatic_result',
        'placed_bookmaker', 'price_recorded_at',
        'custom_parlay_snapshot', 'custom_parlay_results',
    ];

    protected function casts(): array
    {
        return [
            'bet_date' => 'immutable_date',
            'settled_date' => 'immutable_date',
            'stake_cents' => 'integer',
            'return_cents' => 'integer',
            'odds' => 'decimal:2',
            'recommendation_snapshot' => 'array',
            'automatic_settled_at' => 'immutable_datetime',
            'price_recorded_at' => 'immutable_datetime',
            'custom_parlay_snapshot' => 'array', 'custom_parlay_results' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (PersonalBet $bet): void {
            if (! $bet->exists || $bet->isDirty(['odds', 'placed_bookmaker', 'bet_date'])) {
                $bet->price_recorded_at = $bet->odds !== null ? now('UTC') : null;
            }
        });
    }

    protected function betDate(): Attribute
    {
        return Attribute::set(fn ($value): string => CarbonImmutable::parse($value)->toDateString());
    }

    protected function settledDate(): Attribute
    {
        return Attribute::set(fn ($value): ?string => $value === null ? null : CarbonImmutable::parse($value)->toDateString());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function nflPick(): BelongsTo
    {
        return $this->belongsTo(GamePick::class, 'nfl_pick_id');
    }

    public function footballPick(): BelongsTo
    {
        return $this->belongsTo(FootballPick::class);
    }

    public function netCents(): ?int
    {
        return $this->status === 'pending' || $this->return_cents === null
            ? null
            : $this->return_cents - $this->stake_cents;
    }
}
