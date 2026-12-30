<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class FootballTeamFactory extends Factory
{
    public function definition(): array
    {
        return ['external_id' => fake()->unique()->numberBetween(1000, 999999), 'name' => fake()->unique()->city().' FC'];
    }
}
