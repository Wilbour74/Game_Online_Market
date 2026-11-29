<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->string('code', 64)->change();
            $table->foreignId('user_id')->nullable()->change();
            $table->decimal('price', 10, 2)->nullable();
            $table->char('currency', 3)->default('USD');
            $table->unsignedTinyInteger('demo_slot')->nullable();
            $table->string('cheapshark_game_id')->nullable();
            $table->boolean('is_demo')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unique(['game_id', 'demo_slot']);
        });
    }

    public function down(): void
    {
        $keys = DB::table('game_key')->get(['code', 'user_id']);
        foreach ($keys as $key) {
            if ($key->user_id === null || ! ctype_digit((string) $key->code)) {
                throw new RuntimeException(
                    'Cannot roll back game_key inventory migration while generated codes or unassigned keys exist.',
                );
            }
        }

        Schema::table('game_key', function (Blueprint $table) {
            // Sur MySQL, cet index unique porte la clé étrangère de game_id : il faut
            // recréer l'index d'origine avant de le supprimer (erreur 1553).
            $table->index('game_id', 'game_key_game_id_foreign');
            $table->dropUnique(['game_id', 'demo_slot']);
            $table->dropColumn([
                'price',
                'currency',
                'demo_slot',
                'cheapshark_game_id',
                'is_demo',
                'is_active',
            ]);
            $table->foreignId('user_id')->nullable(false)->change();
            $table->integer('code')->change();
        });
    }
};
