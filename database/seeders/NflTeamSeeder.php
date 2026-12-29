<?php

namespace Database\Seeders;

use App\Models\NflTeam;
use Illuminate\Database\Seeder;

class NflTeamSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            NflTeam::factory()->count(4)->create();
        }
    }
}
