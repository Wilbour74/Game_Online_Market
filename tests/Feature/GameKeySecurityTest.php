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

    public function test_the_hash_is_a_hmac_of_the_normalized_code(): void
    {
        $key = GamesKeys::factory()->create(['code' => ' ab-cd ']);

        $this->assertSame(hash_hmac('sha256', 'ABCD', config('app.key')), $key->fresh()->code_hash);
    }

    public function test_spaces_dashes_and_underscores_do_not_make_a_new_code(): void
    {
        $expected = GamesKeys::hashCode('ABCD1234');

        foreach (['abcd-1234', 'ABCD 1234', 'ab_cd_12_34', " a-b c_d\t1234 "] as $code) {
            $this->assertSame($expected, GamesKeys::hashCode($code), $code);
        }
    }

    public function test_unicode_separators_and_invisible_characters_do_not_make_a_new_code(): void
    {
        $expected = GamesKeys::hashCode('ABCD1234');

        foreach ([
            'espace insécable' => "ABCD\u{00A0}1234",
            'espace fine' => "ABCD\u{2009}1234",
            'tiret demi-cadratin' => "ABCD\u{2013}1234",
            'tiret cadratin' => "ABCD\u{2014}1234",
            'trait d\'union insécable' => "ABCD\u{2011}1234",
            'espace de largeur nulle' => "ABCD\u{200B}1234",
            'trait d\'union conditionnel' => "ABCD\u{00AD}1234",
            'marque d\'ordre' => "\u{FEFF}ABCD1234",
            'signe moins' => "ABCD\u{2212}1234",
            'puce trait d\'union' => "ABCD\u{2043}1234",
            'marque de prolongation' => "ABCD\u{30FC}1234",
            'souligné pleine chasse' => "ABCD\u{FF3F}1234",
            'tiret pleine chasse' => "ABCD\u{FF0D}1234",
            'barre oblique' => 'ABCD/1234',
            'point' => 'ABCD.1234',
            'octet nul' => "ABCD\u{0000}1234",
            'caractère de contrôle' => "ABCD\u{0007}1234",
        ] as $label => $code) {
            $this->assertSame($expected, GamesKeys::hashCode($code), $label);
        }
    }

    public function test_letters_digits_and_accents_still_make_different_codes(): void
    {
        $this->assertNotSame(GamesKeys::hashCode('ABCD1234'), GamesKeys::hashCode('ABCD1235'));
        $this->assertNotSame(GamesKeys::hashCode('CAFE1'), GamesKeys::hashCode('CAFÉ1'));
        $this->assertSame('CAFÉ1', GamesKeys::normalizeCode('café-1'));
    }

    public function test_the_hash_follows_a_code_change(): void
    {
        $key = GamesKeys::factory()->create(['code' => 'FIRST']);

        $key->update(['code' => 'SECOND']);

        $this->assertSame(GamesKeys::hashCode('second'), $key->fresh()->code_hash);
    }

    public function test_the_hash_is_filled_when_model_events_are_disabled(): void
    {
        $key = GamesKeys::withoutEvents(fn () => GamesKeys::factory()->create(['code' => 'NO-EVENTS']));

        $this->assertSame(GamesKeys::hashCode('NO-EVENTS'), $key->fresh()->code_hash);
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
