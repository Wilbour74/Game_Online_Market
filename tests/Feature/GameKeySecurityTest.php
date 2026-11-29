<?php

namespace Tests\Feature;

use App\Models\GamesKeys;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GameKeySecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_code_is_encrypted_at_rest(): void
    {
        $key = GamesKeys::factory()->create(['code' => 'SECRET-CODE']);

        $stored = DB::table('game_key')->where('id', $key->id)->value('code');

        $this->assertNotSame('SECRET-CODE', $stored);
        $this->assertSame('SECRET-CODE', Crypt::decryptString($stored));
        $this->assertSame('SECRET-CODE', $key->fresh()->code);
    }

    public function test_separators_do_not_make_a_new_code_but_letters_do(): void
    {
        $expected = GamesKeys::hashCode('ABCD1234');

        foreach (['abcd-1234', 'ABCD 1234', "ABCD\u{00A0}1234", "ABCD\u{2013}1234", "ABCD\u{200B}1234", 'ABCD/1234'] as $code) {
            $this->assertSame($expected, GamesKeys::hashCode($code), $code);
        }

        $this->assertNotSame($expected, GamesKeys::hashCode('ABCD1235'));
        $this->assertSame(hash_hmac('sha256', 'ABCD', config('app.key')), GamesKeys::hashCode(' ab-cd '));
    }

    public function test_the_database_refuses_a_duplicate_code(): void
    {
        GamesKeys::factory()->create(['code' => 'SAME']);

        $this->expectException(UniqueConstraintViolationException::class);

        GamesKeys::factory()->create(['code' => ' same ']);
    }

    public function test_code_and_hash_are_hidden_from_serialization(): void
    {
        $array = GamesKeys::factory()->create()->fresh()->toArray();

        $this->assertArrayNotHasKey('code', $array);
        $this->assertArrayNotHasKey('code_hash', $array);
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = new User(['role' => 'admin', 'name' => 'Test']);

        $this->assertSame('Test', $user->name);
        $this->assertNull($user->getAttributes()['role'] ?? null);
    }
}
