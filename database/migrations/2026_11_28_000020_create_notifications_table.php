<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            // Commande à l'origine de la notification : l'unicité empêche un
            // second envoi du même type au même vendeur pour la même commande.
            $table->unsignedBigInteger('order_id')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['notifiable_type', 'notifiable_id', 'type', 'order_id'], 'notifications_once_per_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
