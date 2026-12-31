<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_bets', function (Blueprint $table): void {
            $table->string('placed_bookmaker', 128)->nullable();
            $table->dateTime('price_recorded_at')->nullable();
        });
        DB::table('personal_bets')->whereNotNull('odds')->update(['price_recorded_at' => DB::raw('updated_at')]);
    }

    public function down(): void
    {
        Schema::table('personal_bets', function (Blueprint $table): void {
            $table->dropColumn(['placed_bookmaker', 'price_recorded_at']);
        });
    }
};
