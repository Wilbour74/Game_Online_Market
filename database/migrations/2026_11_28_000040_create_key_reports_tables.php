<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('key_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            // Une clé ne se signale qu'une fois : l'unicité tient aussi sous requêtes simultanées.
            $table->foreignId('game_key_id')->unique()->constrained('game_key')->restrictOnDelete();
            // Comptes anonymisés, jamais supprimés : le signalement reste.
            $table->foreignId('buyer_id')->constrained('users')->restrictOnDelete();
            // Null pour le stock ggdeals : c'est alors un admin qui répond.
            $table->foreignId('seller_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reason', 32);
            $table->string('description', 1000);
            // Chemin sur le disque privé `key_reports`, jamais une URL publique.
            $table->string('screenshot_path')->nullable();
            // open, seller_replied, refunded, replaced, rejected.
            $table->string('status', 20)->default('open');
            // Création + 72 h : passé ce délai sans réponse, le litige est remboursé.
            $table->timestamp('respond_before');
            $table->timestamp('resolved_at')->nullable();
            // Identifiant du remboursement Stripe, renseigné par le traitement des litiges.
            $table->string('stripe_refund_id')->nullable();
            $table->timestamps();

            // « Mes signalements » de l'acheteur.
            $table->index(['buyer_id', 'created_at']);
            // Litiges d'un vendeur, et ventes bloquées par un litige en cours.
            $table->index(['seller_id', 'status']);
            // Remboursement automatique des signalements restés sans réponse.
            $table->index(['status', 'respond_before']);
        });

        Schema::create('key_report_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('key_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            // buyer, seller, admin ou system.
            $table->string('author_role', 10);
            $table->text('body');
            $table->timestamps();

            $table->index(['key_report_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('key_report_messages');
        Schema::dropIfExists('key_reports');
    }
};
