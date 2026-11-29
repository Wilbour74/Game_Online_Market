<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Une clé ne se signale qu'une fois par code : quand un litige est réglé par un
 * remplacement, le nouveau code peut être signalé à son tour. L'unicité passe de
 * la clé seule à la clé et à l'empreinte du code signalé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('key_reports', function (Blueprint $table) {
            $table->string('key_code_hash', 64)->nullable()->after('game_key_id');
        });

        DB::table('key_reports')->orderBy('id')->each(function (object $report): void {
            DB::table('key_reports')->where('id', $report->id)->update([
                'key_code_hash' => DB::table('game_key')->where('id', $report->game_key_id)->value('code_hash'),
            ]);
        });

        Schema::table('key_reports', function (Blueprint $table) {
            $table->string('key_code_hash', 64)->nullable(false)->change();
        });

        // Le composite d'abord : la clé étrangère garde un index pendant la bascule.
        Schema::table('key_reports', function (Blueprint $table) {
            $table->unique(['game_key_id', 'key_code_hash']);
        });

        Schema::table('key_reports', function (Blueprint $table) {
            $table->dropUnique(['game_key_id']);
        });
    }

    public function down(): void
    {
        // Revenir à « un signalement par clé » est impossible si une clé en a déjà plusieurs.
        $duplicates = DB::table('key_reports')
            ->select('game_key_id')
            ->groupBy('game_key_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('game_key_id');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(sprintf(
                'Rollback impossible : %d clé(s) ont plusieurs signalements (game_key_id : %s). Fusionne ou supprime les doublons avant de revenir en arrière.',
                $duplicates->count(),
                $duplicates->take(10)->implode(', '),
            ));
        }

        Schema::table('key_reports', function (Blueprint $table) {
            $table->unique('game_key_id');
        });

        Schema::table('key_reports', function (Blueprint $table) {
            $table->dropUnique(['game_key_id', 'key_code_hash']);
            $table->dropColumn('key_code_hash');
        });
    }
};
