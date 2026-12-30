<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class BettingBudgetFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory(), 'month' => now()->startOfMonth()->toDateString(), 'limit_cents' => 100000];
    }
}
