<?php

namespace Database\Seeders;

use App\Models\GamePick;
use Illuminate\Database\Seeder;

class GamePickSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('testing')) {
            GamePick::factory()->create();
        }
    }
}
