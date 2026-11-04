<?php

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Vérifié avant tout changement : le DDL MySQL n'est pas transactionnel.
        $this->assertNoDuplicateCodes();

        Schema::table('game_key', function (Blueprint $table) {
            $table->string('status')->default(GameKeyStatus::AVAILABLE->value)->change();
        });

        DB::table('game_key')
            ->where('status', StatusEnum::AWAITING_PAYMENT->value)
            ->update(['status' => GameKeyStatus::AVAILABLE->value]);
        DB::table('game_key')
            ->where('status', StatusEnum::PAID->value)
            ->update(['status' => GameKeyStatus::SOLD->value]);

        Schema::table('game_key', function (Blueprint $table) {
            $table->index('status');
            $table->dropUnique(['code']);
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->text('code')->change();
            $table->string('code_hash', 64)->nullable()->after('code');
        });

        DB::table('game_key')->select(['id', 'code'])->lazyById()->each(function (object $key): void {
            DB::table('game_key')->where('id', $key->id)->update([
                'code' => Crypt::encryptString((string) $key->code),
                'code_hash' => $this->hashCode((string) $key->code),
            ]);
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->string('code_hash', 64)->nullable(false)->change();
            $table->unique('code_hash');
        });
    }

    public function down(): void
    {
        Schema::table('game_key', function (Blueprint $table) {
            $table->dropUnique(['code_hash']);
            $table->dropIndex(['status']);
        });

        Schema::table('game_key', function (Blueprint $table) {
            $table->dropColumn('code_hash');
        });

        DB::table('game_key')->select(['id', 'code'])->lazyById()->each(function (object $key): void {
            DB::table('game_key')->where('id', $key->id)->update([
                'code' => Crypt::decryptString($key->code),
            ]);
        });

        DB::table('game_key')
            ->where('status', GameKeyStatus::SOLD->value)
            ->update(['status' => StatusEnum::PAID->value]);
        DB::table('game_key')
            ->whereIn('status', [GameKeyStatus::AVAILABLE->value, GameKeyStatus::RESERVED->value])
            ->update(['status' => StatusEnum::AWAITING_PAYMENT->value]);

        Schema::table('game_key', function (Blueprint $table) {
            $table->enum('status', [StatusEnum::PAID->value, StatusEnum::AWAITING_PAYMENT->value])
                ->default(StatusEnum::AWAITING_PAYMENT->value)
                ->change();
            $table->string('code', 64)->change();
            $table->unique('code');
        });
    }

    private function assertNoDuplicateCodes(): void
    {
        $seen = [];

        DB::table('game_key')->select(['id', 'code'])->lazyById()->each(function (object $key) use (&$seen): void {
            $hash = $this->hashCode((string) $key->code);

            if (isset($seen[$hash])) {
                throw new RuntimeException(
                    "Codes en double après normalisation : game_key {$seen[$hash]} et {$key->id}. À corriger avant de migrer.",
                );
            }

            $seen[$hash] = $key->id;
        });
    }

    /**
     * Copie figée de GamesKeys::hashCode() : une migration ne doit pas dépendre
     * du modèle, qui évoluera après elle.
     */
    private function hashCode(string $code): string
    {
        $normalized = mb_strtoupper((string) preg_replace('/[\s\-_\p{Z}\p{Pd}\p{Cf}]+/u', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
};
