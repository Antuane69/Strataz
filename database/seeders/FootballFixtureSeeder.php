<?php

namespace Database\Seeders;

use App\Models\FootballFixture;
use Illuminate\Database\Seeder;

class FootballFixtureSeeder extends Seeder
{
    public function run(): void
    {
        FootballFixture::factory()->create();
    }
}
