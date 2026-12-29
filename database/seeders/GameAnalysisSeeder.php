<?php

namespace Database\Seeders;

use App\Models\GameAnalysis;
use Illuminate\Database\Seeder;

class GameAnalysisSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            GameAnalysis::factory()->create();
        }
    }
}
