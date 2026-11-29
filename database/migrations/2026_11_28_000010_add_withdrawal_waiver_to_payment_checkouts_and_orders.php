<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->timestamp('withdrawal_waived_at')->nullable()->after('expires_at');
            $table->string('withdrawal_waiver_version', 20)->nullable()->after('withdrawal_waived_at');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('withdrawal_waived_at')->nullable()->after('expires_at');
            $table->string('withdrawal_waiver_version', 20)->nullable()->after('withdrawal_waived_at');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['withdrawal_waived_at', 'withdrawal_waiver_version']);
        });

        Schema::table('payment_checkouts', function (Blueprint $table) {
            $table->dropColumn(['withdrawal_waived_at', 'withdrawal_waiver_version']);
        });
    }
};
