<?php

namespace Database\Factories;

use App\Models\FootballFixture;
use Illuminate\Database\Eloquent\Factories\Factory;

class FootballAnalysisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'football_fixture_id' => FootballFixture::factory(), 'model' => 'test',
            'input_snapshot' => fn (array $attributes): array => ['kickoff_at' => FootballFixture::findOrFail($attributes['football_fixture_id'])->kickoff_at->toIso8601String()],
            'sources' => [], 'content' => ['headline' => fake()->sentence(), 'summary' => fake()->sentence(), 'factors' => [], 'risks' => [], 'context' => [], 'comparisons' => [], 'recent_games' => []],
            'generated_at' => now(),
        ];
    }
}
