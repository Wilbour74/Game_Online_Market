<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Le filtre « Launcher d'activation » ajoute `launcher` à la requête du
     * catalogue. Sans lui dans l'index, MySQL doit lire chaque ligne pour le
     * tester : l'index n'est plus couvrant. `launcher` vient en dernière
     * colonne, pour que la requête sans filtre reste couverte comme avant.
     *
     * Le nouvel index est créé avant de retirer l'ancien : le catalogue n'est
     * jamais sans index pendant la migration.
     */
    public function up(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->index(['status', 'game_id', 'price', 'promotion', 'user_id', 'launcher'], 'game_key_catalog_launcher_index');
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropIndex('game_key_catalog_index');
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->index(['status', 'game_id', 'price', 'promotion', 'user_id'], 'game_key_catalog_index');
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropIndex('game_key_catalog_launcher_index');
        });
    }
};
