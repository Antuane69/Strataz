<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('personal_bets', function (Blueprint $table) {
            $table->foreignId('nfl_pick_id')->nullable()->constrained('game_picks')->nullOnDelete();
            $table->foreignId('football_pick_id')->nullable()->constrained('football_picks')->nullOnDelete();
            $table->json('recommendation_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('personal_bets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('nfl_pick_id');
            $table->dropConstrainedForeignId('football_pick_id');
            $table->dropColumn('recommendation_snapshot');
        });
    }
};
