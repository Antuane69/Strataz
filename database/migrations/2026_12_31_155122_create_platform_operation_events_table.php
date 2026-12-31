<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_operation_events', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 24);
            $table->string('source', 32);
            $table->string('operation', 64);
            $table->string('status', 24);
            $table->string('message', 255)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedBigInteger('match_id')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->dateTime('occurred_at')->index();
            $table->index(['category', 'source', 'occurred_at']);
            $table->index(['category', 'source', 'match_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_operation_events');
    }
};
