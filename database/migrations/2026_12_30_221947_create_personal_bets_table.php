<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('personal_bets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_id');
            $table->date('bet_date');
            $table->string('sport', 32);
            $table->string('type', 16);
            $table->string('description', 1000);
            $table->unsignedBigInteger('stake_cents');
            $table->decimal('odds', 8, 2)->nullable();
            $table->unsignedBigInteger('return_cents')->nullable();
            $table->string('status', 16)->default('pending');
            $table->date('settled_date')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'client_id']);
            $table->index(['user_id', 'bet_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_bets');
    }
};
