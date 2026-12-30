<?php

namespace Database\Factories;

use App\Models\FootballTeam;
use Illuminate\Database\Eloquent\Factories\Factory;

class FootballFixtureFactory extends Factory
{
    public function definition(): array
    {
        return [
            'external_id' => fake()->unique()->numberBetween(100000, 999999), 'league_id' => 39,
            'season' => now()->year, 'home_team_id' => FootballTeam::factory(), 'away_team_id' => FootballTeam::factory(),
            'kickoff_at' => now()->addHour(), 'status' => 'NS', 'week' => 'Regular Season - 18',
            'calendar_updated_at' => now(),
        ];
    }
}
