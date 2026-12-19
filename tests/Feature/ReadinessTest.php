<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

final class ReadinessTest extends TestCase
{
    public function test_readiness_endpoint_reports_a_live_mysql_84_connection(): void
    {
        // `/` belongs to the people who open the site: it sends a signed-in visitor to
        // the workspace and a stranger to the sign-in screen. The readiness answer is
        // the health route.
        $response = $this->getJson('/health');

        $response->assertOk();
        $response->assertJsonPath('status', 'ok');
        $response->assertJsonPath('engine', 'mysql');

        $version = (string) $response->json('server_version');

        $this->assertMatchesRegularExpression(
            '/^8\.4\./',
            $version,
            'The suite must run against MySQL 8.4; the server reported '.$version
        );
    }
}
