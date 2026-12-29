<?php

namespace Database\Seeders;

use App\Models\NflGame;
use Illuminate\Database\Seeder;

class NflGameSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            NflGame::factory()->count(2)->create();
        }
    }
}
