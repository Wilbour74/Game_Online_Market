<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('game_key')
            ->whereNotNull('demo_slot')
            ->where('code', 'like', 'DEMO-NOT-VALID-%')
            ->update([
                'code' => DB::raw('SUBSTRING(code, 16)'),
            ]);

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropColumn(['is_demo', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->boolean('is_demo')->default(false);
            $table->boolean('is_active')->default(true);
        });

        DB::table('game_key')
            ->whereNotNull('demo_slot')
            ->update(['is_demo' => true]);
    }
};
