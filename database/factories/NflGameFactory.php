<?php

namespace Database\Factories;

use App\Models\NflTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

class NflGameFactory extends Factory
{
    public function definition(): array
    {
        return [
            'external_id' => fake()->unique()->numberBetween(100000, 999999),
            'home_team_id' => NflTeam::factory(), 'away_team_id' => NflTeam::factory(),
            'season' => now()->year, 'stage' => 'Regular Season', 'week' => 'Week 16',
            'kickoff_at' => now()->addHours(4), 'status' => 'NS', 'status_label' => 'Scheduled',
            'venue' => fake()->city().' Stadium', 'calendar_updated_at' => now(),
        ];
    }
}
