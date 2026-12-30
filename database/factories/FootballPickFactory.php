<?php

namespace Database\Factories;

use App\Models\FootballAnalysis;
use Illuminate\Database\Eloquent\Factories\Factory;

class FootballPickFactory extends Factory
{
    public function definition(): array
    {
        return [
            'football_analysis_id' => FootballAnalysis::factory(), 'type' => 'individual', 'market' => 'result_1x2',
            'selection' => 'home', 'odds' => 2.1, 'bookmaker' => 'Test', 'reasoning' => fake()->sentence(),
            'source_refs' => [], 'fingerprint' => hash('sha256', 'result_1x2|home'), 'result' => 'pending',
        ];
    }
}
