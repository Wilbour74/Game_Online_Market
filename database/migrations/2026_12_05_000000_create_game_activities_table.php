<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Activité d'un utilisateur connecté sur le catalogue, pour la
     * recommandation intelligente : fiches de jeux ouvertes (`game_view`) et
     * genres filtrés (`genre_view`). Les achats viennent des commandes.
     */
    public function up(): void
    {
        Schema::create('game_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('game_id')->nullable()->constrained('games')->cascadeOnDelete();
            $table->foreignId('game_type_id')->nullable()->constrained('game_types')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            // Activité récente d'un utilisateur, par type.
            $table->index(['user_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_activities');
    }
};
