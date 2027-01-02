<?php

namespace Database\Factories;

use App\Models\NflGame;
use Illuminate\Database\Eloquent\Factories\Factory;

class GameAnalysisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'nfl_game_id' => NflGame::factory(), 'model' => 'test',
            'input_snapshot' => fn (array $attributes): array => ['match' => ['kickoff_at' => NflGame::findOrFail($attributes['nfl_game_id'])->kickoff_at->toIso8601String()]], 'sources' => [],
            'content' => ['headline' => fake()->sentence(), 'summary' => fake()->paragraph(), 'factors' => [], 'risks' => [], 'context' => []],
            'generated_at' => now(),
        ];
    }
}
