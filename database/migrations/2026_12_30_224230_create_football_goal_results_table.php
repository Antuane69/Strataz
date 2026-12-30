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
        Schema::create('football_goal_results', function (Blueprint $table) {
            $table->unsignedBigInteger('external_id')->primary();
            $table->unsignedSmallInteger('season')->index();
            $table->unsignedBigInteger('home_team_external_id');
            $table->unsignedBigInteger('away_team_external_id');
            $table->dateTime('kickoff_at')->index();
            $table->unsignedTinyInteger('home_goals');
            $table->unsignedTinyInteger('away_goals');
            $table->dateTime('imported_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('football_goal_results');
    }
};
