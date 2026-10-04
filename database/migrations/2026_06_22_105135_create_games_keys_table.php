<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use App\Enums\StatusEnum;


return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('game_key', function (Blueprint $table) {
            $table->id();
            $table->integer('code')->unique();
            $table->enum('status', [StatusEnum::PAID->value, StatusEnum::AWAINTING_PAYMENT->value])->default(StatusEnum::AWAINTING_PAYMENT->value);
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_id')->constrained()->cascadeOnDelete();
            $table->integer('promotion')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('game_key');
    }
};
