<?php

use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', array_map(
                fn (StatusEnum $status): string => $status->value,
                StatusEnum::cases(),
            ))->default(StatusEnum::AWAITING_PAYMENT->value)->change();
            $table->timestamp('expires_at')->nullable()->after('paid_at');
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->enum('status', [
                StatusEnum::PAID->value,
                StatusEnum::AWAITING_PAYMENT->value,
            ])->default(StatusEnum::AWAITING_PAYMENT->value)->change();
            $table->dropColumn('expires_at');
        });
    }
};
