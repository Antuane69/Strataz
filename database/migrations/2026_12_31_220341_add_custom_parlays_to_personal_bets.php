<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_bets', function (Blueprint $table): void {
            $table->json('custom_parlay_snapshot')->nullable();
            $table->json('custom_parlay_results')->nullable();
        });
        Schema::create('personal_bet_parlay_matches', function (Blueprint $table): void {
            $table->foreignId('personal_bet_id')->constrained('personal_bets')->cascadeOnDelete();
            $table->string('league', 12);
            $table->unsignedBigInteger('match_id');
            $table->primary(['personal_bet_id', 'league', 'match_id'], 'personal_parlay_match_pk');
            $table->index(['league', 'match_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_bet_parlay_matches');
        Schema::table('personal_bets', function (Blueprint $table): void {
            $table->dropColumn(['custom_parlay_snapshot', 'custom_parlay_results']);
        });
    }
};
