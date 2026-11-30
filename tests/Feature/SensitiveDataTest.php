<?php

namespace Tests\Feature;

use App\Models\Games;
use App\Models\User;
use App\Support\SentryEventScrubber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Sentry\Event;
use Sentry\ExceptionDataBag;
use Sentry\Frame;
use Sentry\Stacktrace;
use Tests\TestCase;

class SensitiveDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_sentry_events_and_the_session_never_keep_key_codes_or_seller_data(): void
    {
        $this->assertSame('never', config('sentry.max_request_body_size'));

        $frame = new Frame('store', 'KeyController.php', 10, null, null, ['attributes' => ['code' => 'SECRET']]);
        $event = Event::createEvent();
        $event->setRequest(['url' => '/seller/keys', 'headers' => ['x-xsrf-token' => ['jeton']], 'data' => ['code' => 'SECRET', 'price' => 5, 'nested' => ['code_hash' => 'x']]]);
        $event->setExtra(['input' => ['code' => 'SECRET'], 'route' => 'seller.keys.store']);
        $event->setExceptions([new ExceptionDataBag(
            new RuntimeException('panne (Connection: mysql, SQL: insert into game_key (code) values (SECRET))'),
            new Stacktrace([$frame]),
        )]);

        $scrubbed = config('sentry.before_send')($event, null);

        $this->assertSame(['url' => '/seller/keys', 'headers' => [], 'data' => ['price' => 5, 'nested' => []]], $scrubbed->getRequest());
        $this->assertSame(['input' => [], 'route' => 'seller.keys.store'], $scrubbed->getExtra());
        $this->assertSame([], $frame->getVars());
        $this->assertStringNotContainsString('SECRET', $scrubbed->getExceptions()[0]->getValue());

        // Données vendeur et IBAN écrits dans un message.
        $event = Event::createEvent();
        $event->setRequest(['url' => 'https://ggdeals.test/profile', 'data' => [
            'iban' => 'FR1420041010050500013M02606',
            'siren' => '732829320',
            'phone' => '0612345678',
            'birth_date' => '1990-05-17',
            'address_line' => '12 rue des Lilas',
            'contact_email' => 'contact@neokeys.test',
            'identity_document' => 'identite.pdf',
            'firstname' => 'Camille',
            'lastname' => 'Durand',
            'game_id' => 12,
        ]]);
        $event->setExtra(['context' => ['iban' => 'FR1420041010050500013M02606', 'ok' => 'visible']]);
        $event->setMessage('Virement refusé pour FR14 2004 1010 0505 0001 3M02 606 et FR1420041010050500013M02606.');

        $scrubbed = SentryEventScrubber::scrub($event);

        $this->assertSame(['game_id' => 12], $scrubbed->getRequest()['data']);
        $this->assertSame(['context' => ['ok' => 'visible']], $scrubbed->getExtra());
        $this->assertStringNotContainsString('2004', $scrubbed->getMessage());
        $this->assertStringNotContainsString('13M02606', $scrubbed->getMessage());

        // Un code refusé n'est pas remis dans la session.
        $this->actingAs(User::factory()->seller()->create())
            ->from('/seller/keys')
            ->post('/seller/keys', [
                'game_id' => Games::factory()->create()->id,
                'code' => 'SECRET-EN-CLAIR',
                'price' => -1,
            ])
            ->assertSessionHasErrors('price');

        $this->assertNull(session()->getOldInput('code'));
    }
}
