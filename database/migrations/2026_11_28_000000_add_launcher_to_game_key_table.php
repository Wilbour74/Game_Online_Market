<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Launcher d'activation de chaque clé (enum `App\Enums\Launcher`). Tout le
     * catalogue existant vient de Steam : les clés déjà en base reçoivent
     * `steam` par la valeur par défaut. Celle-ci reste ensuite en place pour les
     * écritures directes en base ; l'application, elle, pose toujours le
     * launcher explicitement (saisie vendeur validée, stock ggdeals).
     *
     * Le launcher n'entre pas dans `code_hash` : un même code reste refusé
     * quel que soit son launcher.
     */
    public function up(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->string('launcher', 16)->default('steam')->after('game_id');
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->dropColumn('launcher');
        });
    }
};
