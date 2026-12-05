<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_checkouts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_session_id')->nullable()->unique();
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->decimal('total_price', 10, 2);
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });

        Schema::create('payment_checkout_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_checkout_id')->constrained()->cascadeOnDelete();
            $table->foreignId('game_key_id')->constrained('game_key')->restrictOnDelete();
            $table->decimal('unit_price', 10, 2);
            $table->timestamps();
            $table->unique(['payment_checkout_id', 'game_key_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_checkout_items');
        Schema::dropIfExists('payment_checkouts');
    }
};
