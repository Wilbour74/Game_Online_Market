<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les commandes existantes n'avaient aucun frais : le défaut à 0 les laisse
     * telles quelles, leur `total_price` reste la somme des `unit_price`.
     */
    public function up(): void
    {
        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->decimal('service_fee', 10, 2)->default(0)->after('total_price');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('service_fee', 10, 2)->default(0)->after('total_price');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('service_fee');
        });

        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->dropColumn('service_fee');
        });
    }
};
