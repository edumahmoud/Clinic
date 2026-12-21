<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    /**
     * A provider that takes every message.
     *
     * A code door answers 200 - and registering 202 - only when the message actually
     * went, so a test that walks those doors needs a provider that accepts one. A test
     * about a provider refusing swaps the client and fakes its own answer.
     */
    protected function acceptProviderMessages(): void
    {
        config(['services.authevo.key' => 'test-key']);

        Http::fake([
            '*' => Http::response(['data' => ['message_id' => 'msg-1']], 200),
        ]);
    }
}
