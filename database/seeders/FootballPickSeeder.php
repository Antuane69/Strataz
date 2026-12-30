<?php

namespace Database\Seeders;

use App\Models\FootballPick;
use Illuminate\Database\Seeder;

class FootballPickSeeder extends Seeder
{
    public function run(): void
    {
        FootballPick::factory()->create();
    }
}
