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
        Schema::table('nfl_games', function (Blueprint $table) {
            $table->string('final_sync_status')->nullable();
            $table->dateTime('final_sync_attempted_at')->nullable();
            $table->dateTime('finalized_at')->nullable()->index();
            $table->json('final_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('nfl_games', function (Blueprint $table) {
            $table->dropIndex(['finalized_at']);
            $table->dropColumn(['final_sync_status', 'final_sync_attempted_at', 'finalized_at', 'final_snapshot']);
        });
    }
};
