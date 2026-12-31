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
            $table->string('bet_timezone', 64)->nullable();
            $table->dateTime('automatic_settled_at')->nullable();
            $table->string('automatic_result', 16)->nullable();
            $table->index('status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('personal_bets', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn(['bet_timezone', 'automatic_settled_at', 'automatic_result']);
        });
    }
};
