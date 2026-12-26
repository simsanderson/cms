<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // No test may reach the real internet; fake what it calls.
        Http::preventStrayRequests();

        // The admin theme is built for the release, not for the tests.
        $this->withoutVite();
    }
}
