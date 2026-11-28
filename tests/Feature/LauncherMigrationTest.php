<?php

namespace Tests\Feature;

use App\Enums\Launcher;
use App\Models\GamesKeys;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Rejoue la migration du launcher sur des clés créées avant elle.
 * Pas de RefreshDatabase : le test pilote lui-même les migrations.
 */
class LauncherMigrationTest extends TestCase
{
    private const MIGRATION = '2026_11_28_000000_add_launcher_to_game_key_table';

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToLauncher()]);
    }

    protected function tearDown(): void
    {
        // Sur une vraie base, les tests suivants attendent le schéma complet.
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    /** Revient juste avant la migration, même si d'autres la suivent un jour. */
    private function stepsBackToLauncher(): int
    {
        return DB::table('migrations')->where('migration', '>=', self::MIGRATION)->count();
    }

    private function legacyKey(string $code, string $status = 'available'): int
    {
        $gameId = DB::table('games')->insertGetId(['licence' => 'LIC-'.$code, 'name' => 'Jeu '.$code]);

        return DB::table('game_key')->insertGetId([
            'code' => Crypt::encryptString($code),
            'code_hash' => GamesKeys::hashCode($code),
            'status' => $status,
            'game_id' => $gameId,
            'price' => '12.50',
        ]);
    }

    public function test_existing_keys_become_steam_and_the_rollback_drops_the_column(): void
    {
        $this->assertFalse(Schema::hasColumn('game_key', 'launcher'));
        $available = $this->legacyKey('OLD-1');
        $sold = $this->legacyKey('OLD-2', 'sold');

        Artisan::call('migrate');

        $this->assertTrue(Schema::hasColumn('game_key', 'launcher'));
        $this->assertSame(Launcher::STEAM, GamesKeys::query()->findOrFail($available)->launcher);
        $this->assertSame(Launcher::STEAM, GamesKeys::query()->findOrFail($sold)->launcher);

        GamesKeys::query()->findOrFail($available)->update(['launcher' => Launcher::GOG]);

        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToLauncher()]);

        $this->assertFalse(Schema::hasColumn('game_key', 'launcher'));
        // Les clés et leurs codes survivent au retour arrière.
        $this->assertSame(2, DB::table('game_key')->count());
        $this->assertSame(GamesKeys::hashCode('OLD-1'), DB::table('game_key')->where('id', $available)->value('code_hash'));

        Artisan::call('migrate');

        $this->assertSame(Launcher::STEAM, GamesKeys::query()->findOrFail($available)->launcher);
    }
}
