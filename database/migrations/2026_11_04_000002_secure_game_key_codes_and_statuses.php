<?php

use App\Enums\GameKeyStatus;
use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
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

        // Avant cette migration, `awaiting payment` voulait dire « en vente » comme
        // « dans une commande ». Ce sont les commandes qui tranchent : une clé déjà
        // commandée ne doit pas repartir en vente.
        DB::table('game_key')
            ->where('status', StatusEnum::PAID->value)
            ->update(['status' => GameKeyStatus::SOLD->value]);
        DB::table('game_key')
            ->where('status', StatusEnum::AWAITING_PAYMENT->value)
            ->whereExists($this->orderOfKey(StatusEnum::PAID))
            ->update(['status' => GameKeyStatus::SOLD->value]);
        DB::table('game_key')
            ->where('status', StatusEnum::AWAITING_PAYMENT->value)
            ->whereExists($this->orderOfKey(StatusEnum::AWAITING_PAYMENT))
            ->update(['status' => GameKeyStatus::RESERVED->value]);
        DB::table('game_key')
            ->where('status', StatusEnum::AWAITING_PAYMENT->value)
            ->update(['status' => GameKeyStatus::AVAILABLE->value]);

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
        // Vérifié avant tout changement, comme à l'aller : le DDL MySQL n'est pas
        // transactionnel et un échec à mi-chemin laisserait les codes en clair.
        $this->assertCodesFitTheLegacyColumn();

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

    /**
     * Ligne de commande, au statut donné, qui contient la clé courante.
     */
    private function orderOfKey(StatusEnum $status): Closure
    {
        return fn (Builder $query) => $query
            ->select(DB::raw(1))
            ->from('products_orders')
            ->join('orders', 'orders.id', '=', 'products_orders.order_id')
            ->whereColumn('products_orders.game_key_id', 'game_key.id')
            ->where('orders.status', $status->value);
    }

    /**
     * L'ancienne colonne est un varchar(64) unique, comparé selon la collation
     * de la base : `CAFE-1` et `CAFÉ-1` y sont un doublon sur MySQL, pas pour
     * code_hash. Une table temporaire de même forme rejoue ce contrôle.
     */
    private function assertCodesFitTheLegacyColumn(): void
    {
        Schema::create('game_key_rollback_check', function (Blueprint $table) {
            $table->temporary();
            $table->string('code', 64)->unique();
        });

        try {
            DB::table('game_key')->select(['id', 'code'])->lazyById()->each(function (object $key): void {
                try {
                    DB::table('game_key_rollback_check')->insert(['code' => Crypt::decryptString($key->code)]);
                } catch (QueryException) {
                    throw new RuntimeException(
                        "Retour arrière impossible : le code de game_key {$key->id} ne tient pas dans l'ancienne colonne (doublon pour la base ou plus de 64 caractères). À corriger avant de revenir en arrière.",
                    );
                }
            });
        } finally {
            Schema::drop('game_key_rollback_check');
        }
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
        $normalized = mb_strtoupper((string) preg_replace('/[^\p{Lu}\p{Ll}\p{Lt}\p{Lo}\p{M}\p{N}]+/u', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }
};
