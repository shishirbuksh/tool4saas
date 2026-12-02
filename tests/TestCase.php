<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Keep the suite hermetic: the currency converter refreshes its rates
        // over HTTP, and any test that renders that page would otherwise reach
        // the network. Tests must stub the feed explicitly.
        Http::preventStrayRequests();
    }
}
