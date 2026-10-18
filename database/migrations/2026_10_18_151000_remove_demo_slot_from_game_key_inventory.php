<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->index('game_id');
            $table->dropUnique(['game_id', 'demo_slot']);
            $table->dropColumn(['demo_slot', 'cheapshark_game_id']);
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->unsignedTinyInteger('demo_slot')->nullable();
            $table->string('cheapshark_game_id')->nullable();
            $table->unique(['game_id', 'demo_slot']);
            $table->dropIndex(['game_id']);
        });
    }
};
