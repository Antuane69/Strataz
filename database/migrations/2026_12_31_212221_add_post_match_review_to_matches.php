<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['nfl_games', 'football_fixtures'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->json('post_match_review')->nullable();
                $table->dateTime('post_match_reviewed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['nfl_games', 'football_fixtures'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn(['post_match_review', 'post_match_reviewed_at']);
            });
        }
    }
};
