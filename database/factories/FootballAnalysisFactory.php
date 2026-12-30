<?php

namespace Database\Factories;

use App\Models\FootballFixture;
use Illuminate\Database\Eloquent\Factories\Factory;

class FootballAnalysisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'football_fixture_id' => FootballFixture::factory(), 'model' => 'test', 'input_snapshot' => [],
            'sources' => [], 'content' => ['headline' => fake()->sentence(), 'summary' => fake()->sentence(), 'factors' => [], 'risks' => [], 'context' => [], 'comparisons' => [], 'recent_games' => []],
            'generated_at' => now(),
        ];
    }
}
