<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('games', 'platforms')) {
            Schema::table('games', function (Blueprint $table) {
                $table->dropColumn('platforms');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasColumn('games', 'platforms')) {
            Schema::table('games', function (Blueprint $table) {
                $table->json('platforms')->nullable();
            });
        }
    }
};
