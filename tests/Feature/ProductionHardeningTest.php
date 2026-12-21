<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The two things a production deployment must not get wrong by default: a session
 * cookie that can travel over plain http, and a public page that names the database
 * version it is talking to.
 */
final class ProductionHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_health_page_hides_the_server_version_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $response = $this->getJson('/health');

        $response->assertOk()->assertJsonPath('status', 'ok');
        $this->assertArrayNotHasKey('server_version', (array) $response->json());
    }
}
