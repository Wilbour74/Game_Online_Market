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
    public function test_seller_fields_and_written_ibans_never_reach_a_report(): void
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
        $event->setMessage('Virement refusé pour FR14 2004 1010 0505 0001 3M02 606 et FR1420041010050500013M02606.');

        $scrubbed = SentryEventScrubber::scrub($event);

        $this->assertSame(['game_id' => 12], $scrubbed->getRequest()['data']);
        $this->assertSame(['context' => ['ok' => 'visible']], $scrubbed->getExtra());
        $this->assertStringNotContainsString('2004', $scrubbed->getMessage());
        $this->assertStringNotContainsString('13M02606', $scrubbed->getMessage());
    }
}
