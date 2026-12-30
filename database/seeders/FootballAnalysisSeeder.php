<?php

namespace Database\Seeders;

use App\Models\FootballAnalysis;
use Illuminate\Database\Seeder;

class FootballAnalysisSeeder extends Seeder
{
    public function run(): void
    {
        FootballAnalysis::factory()->create();
    }
}
