<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nfl_model_games', function (Blueprint $table): void {
            $table->string('game_id', 32)->primary();
            $table->unsignedSmallInteger('season');
            $table->dateTime('kickoff_at');
            $table->string('home_team', 4);
            $table->string('away_team', 4);
            $table->boolean('neutral_site')->default(false);
            $table->unsignedSmallInteger('home_points')->nullable();
            $table->unsignedSmallInteger('away_points')->nullable();
            $table->json('home_stats')->nullable();
            $table->json('away_stats')->nullable();
            $table->string('roof', 16)->nullable();
            $table->float('temperature_c')->nullable();
            $table->float('wind_kmh')->nullable();
            $table->float('spread_line')->nullable();
            $table->float('total_line')->nullable();
            $table->dateTime('imported_at');
            $table->index(['season', 'kickoff_at']);
            $table->index('kickoff_at');
        });
        Schema::create('nfl_model_player_games', function (Blueprint $table): void {
            $table->string('game_id', 32);
            $table->string('player_id', 32);
            $table->string('player_name');
            $table->string('player_key');
            $table->string('team', 4);
            $table->string('position', 8);
            $table->json('stats');
            $table->primary(['game_id', 'player_id']);
            $table->index(['player_key', 'team']);
            $table->foreign('game_id')->references('game_id')->on('nfl_model_games')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nfl_model_player_games');
        Schema::dropIfExists('nfl_model_games');
    }
};
