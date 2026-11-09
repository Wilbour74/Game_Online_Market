<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Rejoue les migrations de l'espace profil sur des données au format précédent.
 * Pas de RefreshDatabase : le test pilote lui-même les migrations.
 */
class ProfileSpaceMigrationsTest extends TestCase
{
    /** Première des 4 migrations de l'espace profil. */
    private const FIRST_PROFILE_SPACE_MIGRATION = '2026_11_04_000001_add_seller_and_account_fields_to_users_table';

    private int $gameId;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        Artisan::call('migrate:fresh');
        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToProfileSpace()]);

        $this->userId = DB::table('users')->insertGetId([
            'name' => 'Jean Dupont',
            'firstname' => 'Jean',
            'lastname' => 'Dupont',
            'email' => 'jean@example.test',
            'password' => 'x',
        ]);
        $this->gameId = DB::table('games')->insertGetId(['licence' => 'LIC-1', 'name' => 'Portal']);
    }

    protected function tearDown(): void
    {
        // Sur une vraie base, les tests suivants attendent le schéma complet.
        Artisan::call('migrate:fresh');

        parent::tearDown();
    }

    /**
     * Revient juste avant l'espace profil, y compris les migrations ajoutées
     * depuis : un nombre fixe ne suivrait pas les nouvelles migrations.
     */
    private function stepsBackToProfileSpace(): int
    {
        return DB::table('migrations')->where('migration', '>=', self::FIRST_PROFILE_SPACE_MIGRATION)->count();
    }

    private function legacyKey(string $code, string $status, ?string $price = '12.50'): int
    {
        return DB::table('game_key')->insertGetId([
            'code' => $code,
            'status' => $status,
            'game_id' => $this->gameId,
            'price' => $price,
        ]);
    }

    public function test_existing_data_is_converted_and_can_be_rolled_back(): void
    {
        $available = $this->legacyKey('abc-123', 'awaiting payment');
        $inPaidOrder = $this->legacyKey('GHI-789', 'awaiting payment');
        $sold = $this->legacyKey('DEF-456', 'paid', null);
        $paidOrder = DB::table('orders')->insertGetId([
            'user_id' => $this->userId,
            'total_price' => 12.5,
            'status' => 'paid',
            'created_at' => '2026-10-01 10:00:00',
            'updated_at' => '2026-10-02 11:00:00',
        ]);
        $pendingOrder = DB::table('orders')->insertGetId([
            'user_id' => $this->userId,
            'total_price' => 3,
            'status' => 'awaiting payment',
            'updated_at' => '2026-10-02 11:00:00',
        ]);
        DB::table('products_orders')->insert([
            ['order_id' => $paidOrder, 'game_key_id' => $inPaidOrder],
            ['order_id' => $pendingOrder, 'game_key_id' => $sold],
        ]);

        Artisan::call('migrate');

        $key = GamesKeys::query()->findOrFail($available);
        $this->assertSame('available', $key->status->value);
        $this->assertSame('abc-123', $key->code);
        $this->assertSame(GamesKeys::hashCode('ABC-123'), $key->code_hash);
        $this->assertNotSame('abc-123', DB::table('game_key')->where('id', $available)->value('code'));
        $this->assertSame('sold', GamesKeys::query()->findOrFail($sold)->status->value);
        $this->assertSame('sold', GamesKeys::query()->findOrFail($inPaidOrder)->status->value);

        $this->assertSame('2026-10-02 11:00:00', DB::table('orders')->where('id', $paidOrder)->value('paid_at'));
        $this->assertNull(DB::table('orders')->where('id', $pendingOrder)->value('paid_at'));
        $this->assertEquals(12.5, DB::table('products_orders')->where('game_key_id', $inPaidOrder)->value('unit_price'));
        $this->assertEquals(3, DB::table('products_orders')->where('game_key_id', $sold)->value('unit_price'));

        DB::table('game_key')->insert([
            'code' => Crypt::encryptString('RESERVED-1'),
            'code_hash' => GamesKeys::hashCode('RESERVED-1'),
            'status' => 'reserved',
            'game_id' => $this->gameId,
        ]);

        Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToProfileSpace()]);

        $this->assertFalse(Schema::hasColumn('game_key', 'code_hash'));
        $this->assertFalse(Schema::hasColumn('orders', 'paid_at'));
        $this->assertFalse(Schema::hasColumn('products_orders', 'unit_price'));
        $this->assertFalse(Schema::hasColumn('users', 'seller_status'));
        $this->assertSame(
            ['abc-123' => 'awaiting payment', 'GHI-789' => 'paid', 'DEF-456' => 'paid', 'RESERVED-1' => 'awaiting payment'],
            DB::table('game_key')->orderBy('id')->pluck('status', 'code')->all(),
        );
    }

    public function test_a_key_already_ordered_does_not_go_back_on_sale(): void
    {
        $forSale = $this->legacyKey('FOR-SALE', 'awaiting payment');
        $inPaidOrder = $this->legacyKey('IN-PAID', 'awaiting payment');
        $inPendingOrder = $this->legacyKey('IN-PENDING', 'awaiting payment');
        $paidInPendingOrder = $this->legacyKey('PAID-PENDING', 'paid');
        $paidOrder = DB::table('orders')->insertGetId(['user_id' => $this->userId, 'total_price' => 12.5, 'status' => 'paid']);
        $pendingOrder = DB::table('orders')->insertGetId(['user_id' => $this->userId, 'total_price' => 25, 'status' => 'awaiting payment']);
        DB::table('products_orders')->insert([
            ['order_id' => $paidOrder, 'game_key_id' => $inPaidOrder],
            ['order_id' => $pendingOrder, 'game_key_id' => $inPendingOrder],
            ['order_id' => $pendingOrder, 'game_key_id' => $paidInPendingOrder],
        ]);

        Artisan::call('migrate');

        $this->assertSame(
            [$forSale => 'available', $inPaidOrder => 'sold', $inPendingOrder => 'reserved', $paidInPendingOrder => 'sold'],
            DB::table('game_key')->orderBy('id')->pluck('status', 'id')->all(),
        );
    }

    public function test_the_paid_price_includes_the_promotion(): void
    {
        $promoted = DB::table('game_key')->insertGetId([
            'code' => 'PROMO-20', 'status' => 'paid', 'game_id' => $this->gameId, 'price' => '50.00', 'promotion' => 20,
        ]);
        $rounded = DB::table('game_key')->insertGetId([
            'code' => 'PROMO-15', 'status' => 'paid', 'game_id' => $this->gameId, 'price' => '19.99', 'promotion' => 15,
        ]);
        $plain = $this->legacyKey('NO-PROMO', 'paid', '10.00');
        $unpriced = $this->legacyKey('NO-PRICE', 'paid', null);
        $order = DB::table('orders')->insertGetId(['user_id' => $this->userId, 'total_price' => 70, 'status' => 'paid']);
        DB::table('products_orders')->insert(array_map(
            fn (int $key): array => ['order_id' => $order, 'game_key_id' => $key],
            [$promoted, $rounded, $plain, $unpriced],
        ));

        Artisan::call('migrate');

        // 40 + 16,99 + 10 = 66,99 : la ligne sans prix reçoit les 3,01 restants.
        $this->assertEquals(
            [40.00, 16.99, 10.00, 3.01],
            DB::table('products_orders')->orderBy('id')->pluck('unit_price')->map(fn ($price): float => (float) $price)->all(),
        );
    }

    public function test_the_rollback_stops_before_any_change_when_codes_collide_in_the_legacy_column(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->markTestSkipped('Seule la collation de MySQL confond CAFE-1 et CAFÉ-1.');
        }

        Artisan::call('migrate');
        GamesKeys::factory()->create(['code' => 'CAFE-1']);
        $accented = GamesKeys::factory()->create(['code' => 'CAFÉ-1']);

        try {
            Artisan::call('migrate:rollback', ['--step' => $this->stepsBackToProfileSpace()]);
            $this->fail('Le retour arrière aurait dû être refusé.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Retour arrière impossible', $exception->getMessage());
        }

        // Les codes restent chiffrés et le retour arrière reste possible une fois corrigé.
        $this->assertTrue(Schema::hasColumn('game_key', 'code_hash'));
        $this->assertSame('CAFÉ-1', $accented->fresh()->code);

        // Les migrations 3, 4 et suivantes sont déjà revenues en arrière : il en reste 2.
        $accented->delete();
        Artisan::call('migrate:rollback', ['--step' => 2]);

        $this->assertFalse(Schema::hasColumn('game_key', 'code_hash'));
        $this->assertSame(['CAFE-1'], DB::table('game_key')->pluck('code')->all());
    }

    public function test_the_lookup_columns_are_indexed(): void
    {
        Artisan::call('migrate');

        // `status` ouvre l'index du catalogue, qui remplace son index simple.
        $this->assertContains('status', array_map(
            fn (array $index): string => $index['columns'][0],
            Schema::getIndexes('game_key'),
        ));
        $this->assertTrue(Schema::hasIndex('users', ['role']));
        $this->assertTrue(Schema::hasIndex('users', ['seller_status']));
        $this->assertTrue(Schema::hasIndex('orders', ['created_at']));
    }

    public function test_paid_at_falls_back_on_the_creation_date(): void
    {
        $order = DB::table('orders')->insertGetId([
            'user_id' => $this->userId,
            'total_price' => 5,
            'status' => 'paid',
            'created_at' => '2026-09-01 08:00:00',
        ]);

        Artisan::call('migrate');

        $this->assertSame('2026-09-01 08:00:00', DB::table('orders')->where('id', $order)->value('paid_at'));
    }

    public function test_unpriced_lines_share_what_the_order_total_leaves_exactly(): void
    {
        $priced = $this->legacyKey('PRICED', 'paid', '4.00');
        $first = $this->legacyKey('FREE-1', 'paid', null);
        $second = $this->legacyKey('FREE-2', 'paid', null);
        $third = $this->legacyKey('FREE-3', 'paid', null);
        $order = DB::table('orders')->insertGetId(['user_id' => $this->userId, 'total_price' => 14, 'status' => 'paid']);
        DB::table('products_orders')->insert(array_map(
            fn (int $key): array => ['order_id' => $order, 'game_key_id' => $key],
            [$priced, $first, $second, $third],
        ));

        Artisan::call('migrate');

        $this->assertEquals(
            [4.00, 3.34, 3.33, 3.33],
            DB::table('products_orders')->orderBy('id')->pluck('unit_price')->map(fn ($price): float => (float) $price)->all(),
        );
    }

    public function test_the_migration_hash_stays_identical_to_the_model_hash(): void
    {
        $code = " ab-cd_ef\u{00A0}12\u{2014}3\u{200B}4 ";
        $key = $this->legacyKey($code, 'paid');

        Artisan::call('migrate');

        $this->assertSame(GamesKeys::hashCode($code), DB::table('game_key')->where('id', $key)->value('code_hash'));
    }

    public function test_the_encryption_migration_does_not_depend_on_the_model(): void
    {
        $source = file_get_contents(database_path('migrations/2026_11_04_000002_secure_game_key_codes_and_statuses.php'));

        $this->assertStringNotContainsString('App\\Models', $source);
    }

    public function test_the_migration_stops_before_any_change_on_duplicate_codes(): void
    {
        $this->legacyKey('dup-1', 'paid');
        $this->legacyKey('dup_1', 'paid');

        try {
            Artisan::call('migrate');
            $this->fail('La migration aurait dû être refusée.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('Codes en double', $exception->getMessage());
        }

        $this->assertFalse(Schema::hasColumn('game_key', 'code_hash'));
        $this->assertSame(2, DB::table('game_key')->where('status', 'paid')->count());
    }
}
