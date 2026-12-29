<?php

namespace Database\Factories;

use App\Models\GameAnalysis;
use Illuminate\Database\Eloquent\Factories\Factory;

class GamePickFactory extends Factory
{
    public function definition(): array
    {
        return [
            'game_analysis_id' => GameAnalysis::factory(), 'type' => 'individual',
            'market' => 'moneyline', 'selection' => 'home', 'odds' => 1.85,
            'bookmaker' => 'Fixture', 'reasoning' => fake()->sentence(),
            'fingerprint' => hash('sha256', 'moneyline|home'), 'result' => 'pending',
        ];
    }
}
