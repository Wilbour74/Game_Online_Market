<?php

namespace Tests\Feature;

use App\Support\SentryEventScrubber;
use Sentry\Event;
use Tests\TestCase;

/**
 * Les données d'un vendeur ne partent jamais dans un rapport d'erreur.
 */
class SellerDataScrubberTest extends TestCase
{
    public function test_seller_fields_are_removed_from_the_request_and_the_extra_data(): void
    {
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

        $scrubbed = SentryEventScrubber::scrub($event);

        $this->assertSame(['game_id' => 12], $scrubbed->getRequest()['data']);
        $this->assertSame(['context' => ['ok' => 'visible']], $scrubbed->getExtra());
    }

    public function test_an_iban_written_in_a_message_is_masked(): void
    {
        $event = Event::createEvent();
        $event->setMessage('Virement refusé pour FR14 2004 1010 0505 0001 3M02 606 et FR1420041010050500013M02606.');

        $message = SentryEventScrubber::scrub($event)->getMessage();

        $this->assertStringNotContainsString('2004', $message);
        $this->assertStringNotContainsString('13M02606', $message);
        $this->assertStringContainsString('Virement refusé pour', $message);
    }
}
