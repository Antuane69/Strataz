<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('football_teams', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id')->unique();
            $table->string('name');
            $table->string('logo')->nullable();
            $table->timestamps();
        });

        Schema::create('football_fixtures', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('external_id')->unique();
            $table->unsignedSmallInteger('league_id')->default(39);
            $table->unsignedSmallInteger('season');
            $table->foreignId('home_team_id')->constrained('football_teams');
            $table->foreignId('away_team_id')->constrained('football_teams');
            $table->dateTime('kickoff_at')->index();
            $table->string('week')->nullable();
            $table->string('status', 16);
            $table->string('status_label')->nullable();
            $table->string('venue')->nullable();
            $table->string('city')->nullable();
            $table->json('scores')->nullable();
            $table->json('detail')->nullable();
            $table->json('final_snapshot')->nullable();
            $table->dateTime('calendar_updated_at');
            $table->dateTime('detail_updated_at')->nullable();
            $table->dateTime('detail_requested_at')->nullable();
            $table->dateTime('next_refresh_at')->nullable()->index();
            $table->dateTime('finalized_at')->nullable()->index();
            $table->string('detail_status')->default('pending');
            $table->timestamps();
        });

        Schema::create('football_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('football_fixture_id')->constrained()->cascadeOnDelete();
            $table->string('model');
            $table->json('input_snapshot');
            $table->json('sources');
            $table->json('content');
            $table->dateTime('generated_at')->index();
            $table->timestamps();
        });

        Schema::create('football_picks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('football_analysis_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('market');
            $table->string('selection');
            $table->decimal('line', 8, 2)->nullable();
            $table->decimal('odds', 10, 3)->nullable();
            $table->string('bookmaker')->nullable();
            $table->json('legs')->nullable();
            $table->text('reasoning');
            $table->text('risk')->nullable();
            $table->json('source_refs');
            $table->string('fingerprint', 64)->index();
            $table->string('result')->default('pending')->index();
            $table->dateTime('settled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('football_picks');
        Schema::dropIfExists('football_analyses');
        Schema::dropIfExists('football_fixtures');
        Schema::dropIfExists('football_teams');
    }
};
