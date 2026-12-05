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

    public function test_the_code_is_encrypted_hidden_normalized_and_unique(): void
    {
        $key = GamesKeys::factory()->create(['code' => 'SECRET-CODE']);

        $stored = DB::table('game_key')->where('id', $key->id)->value('code');
        $this->assertNotSame('SECRET-CODE', $stored);
        $this->assertSame('SECRET-CODE', Crypt::decryptString($stored));
        $this->assertSame('SECRET-CODE', $key->fresh()->code);

        $array = $key->fresh()->toArray();
        $this->assertArrayNotHasKey('code', $array);
        $this->assertArrayNotHasKey('code_hash', $array);

        // Les séparateurs ne font pas un autre code, les lettres oui.
        $expected = GamesKeys::hashCode('ABCD1234');
        foreach (['abcd-1234', 'ABCD 1234', "ABCD\u{00A0}1234", "ABCD\u{200B}1234", 'ABCD/1234'] as $code) {
            $this->assertSame($expected, GamesKeys::hashCode($code), $code);
        }
        $this->assertNotSame($expected, GamesKeys::hashCode('ABCD1235'));

        $this->expectException(UniqueConstraintViolationException::class);

        GamesKeys::factory()->create(['code' => ' secret-code ']);
    }

    public function test_role_is_not_mass_assignable(): void
    {
        $user = new User(['role' => 'admin', 'name' => 'Test']);

        $this->assertSame('Test', $user->name);
        $this->assertNull($user->getAttributes()['role'] ?? null);
    }
}
