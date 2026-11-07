<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le catalogue agrège les clés en vente par jeu (nombre et prix payé le plus
     * bas). Cet index couvre la requête : MySQL lit les clés `available` déjà
     * groupées par jeu, sans table temporaire ni accès aux lignes.
     *
     * Il commence par `status` : l'index simple `game_key_status_index` en est un
     * préfixe et devient redondant. Il est recréé au retour arrière.
     */
    public function up(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->index(['status', 'game_id', 'price', 'promotion', 'user_id'], 'game_key_catalog_index');
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropIndex('game_key_status_index');
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->index('status', 'game_key_status_index');
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropIndex('game_key_catalog_index');
        });
    }
};
