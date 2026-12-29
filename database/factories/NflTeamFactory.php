<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

class NflTeamFactory extends Factory
{
    public function definition(): array
    {
        return ['external_id' => fake()->unique()->numberBetween(1000, 99999), 'name' => fake()->city().' Football', 'logo' => null];
    }
}
