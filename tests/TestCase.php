<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Le front construit ses pages à part : les tests du back ne dépendent
        // pas du manifeste Vite.
        $this->withoutVite();

        // Aucun test ne joint RAWG, Steam, CheapShark ni aucun autre service :
        // une requête HTTP non simulée fait échouer le test.
        Http::preventStrayRequests();
    }
}
