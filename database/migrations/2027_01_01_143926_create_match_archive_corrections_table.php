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
        Schema::create('match_archive_corrections', function (Blueprint $table) {
            $table->id();
            $table->string('league', 16);
            $table->unsignedBigInteger('match_id');
            $table->unsignedInteger('version');
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('previous_snapshot');
            $table->json('corrected_snapshot');
            $table->json('previous_detail')->nullable();
            $table->timestamp('confirmed_at');
            $table->unique(['league', 'match_id', 'version']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('match_archive_corrections');
    }
};
