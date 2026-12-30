<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PersonalBetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'client_id' => Str::uuid()->toString(),
            'bet_date' => now()->toDateString(),
            'sport' => 'american_football',
            'type' => 'individual',
            'description' => fake()->sentence(),
            'stake_cents' => 5000,
            'odds' => '2.00',
            'status' => 'pending',
        ];
    }

    public function won(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'won',
            'return_cents' => $attributes['stake_cents'] * 2,
            'settled_date' => $attributes['bet_date'],
        ]);
    }
}
