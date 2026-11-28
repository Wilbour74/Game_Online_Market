<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * La migration des profils vendeurs se défait et se rejoue.
 * Pas de RefreshDatabase : le test pilote lui-même les migrations.
 */
class SellerProfileMigrationTest extends TestCase
{
    private const MIGRATION = '2026_11_28_000020_create_seller_profiles_table';

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
    }

    protected function tearDown(): void
    {
        // Sur une vraie base, les tests suivants attendent le schéma complet.
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    public function test_the_table_is_one_row_per_user_and_the_rollback_drops_it(): void
    {
        $this->assertTrue(Schema::hasTable('seller_profiles'));
        $this->assertTrue(Schema::hasIndex('seller_profiles', ['user_id'], 'unique'));
        // Les 15 colonnes du profil n'ont pas été ajoutées à `users`.
        $this->assertFalse(Schema::hasColumn('users', 'iban'));
        $this->assertFalse(Schema::hasColumn('users', 'siren'));

        $steps = DB::table('migrations')->where('migration', '>=', self::MIGRATION)->count();
        Artisan::call('migrate:rollback', ['--step' => $steps]);

        $this->assertFalse(Schema::hasTable('seller_profiles'));
        $this->assertTrue(Schema::hasTable('users'));

        Artisan::call('migrate');

        $this->assertTrue(Schema::hasTable('seller_profiles'));
    }

    public function test_the_profile_is_deleted_with_its_user(): void
    {
        $user = DB::table('users')->insertGetId([
            'name' => 'A B', 'firstname' => 'A', 'lastname' => 'B',
            'email' => 'ab@example.test', 'password' => 'x', 'role' => 'user',
        ]);
        DB::table('seller_profiles')->insert(['user_id' => $user, 'type' => 'individual']);

        DB::table('users')->where('id', $user)->delete();

        $this->assertSame(0, DB::table('seller_profiles')->count());
    }
}
