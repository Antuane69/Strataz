<?php

namespace Database\Seeders;

use App\Models\BettingBudget;
use Illuminate\Database\Seeder;

class BettingBudgetSeeder extends Seeder
{
    public function run(): void
    {
        BettingBudget::factory()->create();
    }
}
