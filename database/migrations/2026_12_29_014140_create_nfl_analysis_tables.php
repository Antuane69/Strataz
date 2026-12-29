<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nfl_teams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id')->unique();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->timestamps();
        });

        Schema::create('nfl_games', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id')->unique();
            $table->foreignId('home_team_id')->constrained('nfl_teams');
            $table->foreignId('away_team_id')->constrained('nfl_teams');
            $table->unsignedSmallInteger('season');
            $table->string('stage')->nullable();
            $table->string('week')->nullable();
            $table->dateTime('kickoff_at')->index();
            $table->string('status', 16);
            $table->string('status_label')->nullable();
            $table->string('venue')->nullable();
            $table->string('city')->nullable();
            $table->json('scores')->nullable();
            $table->dateTime('calendar_updated_at');
            $table->json('detail')->nullable();
            $table->dateTime('detail_updated_at')->nullable();
            $table->dateTime('detail_requested_at')->nullable();
            $table->dateTime('next_refresh_at')->nullable()->index();
            $table->string('detail_status')->default('pending');
            $table->timestamps();
        });

        Schema::create('game_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('nfl_game_id')->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->json('input_snapshot');
            $table->json('sources');
            $table->json('content');
            $table->dateTime('generated_at')->index();
            $table->timestamps();
        });

        Schema::create('game_picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('market');
            $table->string('selection');
            $table->decimal('line', 8, 2)->nullable();
            $table->decimal('odds', 10, 3)->nullable();
            $table->string('bookmaker')->nullable();
            $table->json('legs')->nullable();
            $table->text('reasoning');
            $table->text('risk')->nullable();
            $table->json('source_refs')->nullable();
            $table->string('fingerprint', 64)->index();
            $table->string('result')->default('pending')->index();
            $table->dateTime('settled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_picks');
        Schema::dropIfExists('game_analyses');
        Schema::dropIfExists('nfl_games');
        Schema::dropIfExists('nfl_teams');
    }
};
