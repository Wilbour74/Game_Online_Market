<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('seller_status')->nullable()->after('role');
            $table->timestamp('seller_requested_at')->nullable()->after('seller_status');
            $table->timestamp('suspended_at')->nullable()->after('seller_requested_at');
            $table->timestamp('anonymized_at')->nullable()->after('suspended_at');
            $table->index('role');
            $table->index('seller_status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropIndex(['seller_status']);
            $table->dropColumn(['seller_status', 'seller_requested_at', 'suspended_at', 'anonymized_at']);
        });
    }
};
