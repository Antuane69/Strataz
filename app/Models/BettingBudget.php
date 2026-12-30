<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BettingBudget extends Model
{
    use HasFactory;

    protected $fillable = ['month', 'limit_cents'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'limit_cents' => 'integer'];
    }

    protected function month(): Attribute
    {
        return Attribute::set(fn ($value): string => CarbonImmutable::parse($value)->toDateString());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
