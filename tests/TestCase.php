<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No real HTTP from tests. Password::uncompromised() asks HIBP:
        // an empty range response means "not found in any breach".
        // Assets are built by Vite only for the browser; tests do not need the manifest.
        $this->withoutVite();

        Http::preventStrayRequests();
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    }
}
