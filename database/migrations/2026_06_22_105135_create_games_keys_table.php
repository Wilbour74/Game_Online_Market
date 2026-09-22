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
        Schema::create('games_keys', function (Blueprint $table) {
            $table->uuid();
            $table->string('code')->unique();
            $table->enum('status', [StatusEnum::PAID->value, StatusEnum::AWAINTING_PAYMENT->value])->default(StatusEnum::AWAINTING_PAYMENT->value);
            $table->foreignId('user_id');
            $table->foreignId('game_id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('games_keys');
    }
};
