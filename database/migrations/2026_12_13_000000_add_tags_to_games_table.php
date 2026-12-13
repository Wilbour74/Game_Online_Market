<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tags RAWG d'un jeu (slugs anglais : « zombies », « co-op »…). Les genres
     * RAWG disent seulement « Action » ou « Adventure » : les tags donnent au
     * conseiller IA le thème du jeu. Rempli à l'import et par `games:tags`.
     */
    public function up(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->json('tags')->nullable()->after('steam_id');
        });
    }

    public function down(): void
    {
        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('tags');
        });
    }
};
