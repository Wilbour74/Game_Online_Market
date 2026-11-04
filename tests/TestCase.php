<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Le front construit ses pages à part : les tests du back ne dépendent
        // pas du manifeste Vite.
        $this->withoutVite();
    }
}
