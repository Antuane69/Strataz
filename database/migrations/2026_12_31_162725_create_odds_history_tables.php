<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odds_captures', function (Blueprint $table): void {
            $table->id();
            $table->char('capture_key', 64)->unique();
            $table->string('league', 12);
            $table->unsignedBigInteger('match_id');
            $table->dateTime('kickoff_at');
            $table->dateTime('received_at');
            $table->dateTime('last_source_at')->nullable();
            $table->string('origin', 16);
            $table->unsignedInteger('offer_count');
            $table->index(['league', 'match_id', 'kickoff_at', 'received_at'], 'odds_capture_match_time_idx');
        });
        Schema::create('odds_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('capture_id')->constrained('odds_captures')->cascadeOnDelete();
            $table->char('offer_key', 64);
            $table->char('selection_key', 64);
            $table->string('market', 128);
            $table->string('selection', 32);
            $table->decimal('line', 10, 3)->nullable();
            $table->string('team_side', 8)->nullable();
            $table->string('player_name', 160)->nullable();
            $table->unsignedBigInteger('player_id')->nullable();
            $table->string('bookmaker', 128);
            $table->string('bookmaker_key', 128);
            $table->unsignedBigInteger('bookmaker_id')->nullable();
            $table->decimal('odds', 12, 3);
            $table->dateTime('observed_at');
            $table->unique(['capture_id', 'offer_key']);
            $table->index(['capture_id', 'selection_key']);
            $table->index(['selection_key', 'capture_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odds_observations');
        Schema::dropIfExists('odds_captures');
    }
};
