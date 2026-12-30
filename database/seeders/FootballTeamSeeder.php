<?php

namespace Database\Seeders;

use App\Models\FootballTeam;
use Illuminate\Database\Seeder;

class FootballTeamSeeder extends Seeder
{
    public function run(): void
    {
        FootballTeam::factory()->create();
    }
}
