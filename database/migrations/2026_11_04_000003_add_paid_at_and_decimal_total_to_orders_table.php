<?php

use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('total_price', 10, 2)->change();
            $table->timestamp('paid_at')->nullable()->after('status');
            $table->index(['status', 'paid_at']);
            $table->index('created_at');
        });

        DB::table('orders')
            ->where('status', StatusEnum::PAID->value)
            ->update(['paid_at' => DB::raw('COALESCE(updated_at, created_at)')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['status', 'paid_at']);
            $table->dropIndex(['created_at']);
            $table->dropColumn('paid_at');
            $table->float('total_price')->change();
        });
    }
};
