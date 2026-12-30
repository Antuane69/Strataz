<?php

namespace Database\Seeders;

use App\Models\PersonalBet;
use App\Models\User;
use Illuminate\Database\Seeder;

class PersonalBetSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::factory()->create();
        PersonalBet::factory()->for($user)->count(3)->create();
        PersonalBet::factory()->for($user)->won()->count(2)->create();
    }
}
