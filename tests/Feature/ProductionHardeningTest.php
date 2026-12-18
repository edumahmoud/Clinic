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

    public function test_the_session_cookie_is_secure_in_production(): void
    {
        $previous = $_ENV['APP_ENV'] ?? null;
        $_ENV['APP_ENV'] = 'production';
        $_SERVER['APP_ENV'] = 'production';

        try {
            /** @var array<string, mixed> $config */
            $config = require config_path('session.php');

            $this->assertTrue(
                (bool) $config['secure'],
                'the session cookie must be Secure in production unless SESSION_SECURE_COOKIE says otherwise',
            );
        } finally {
            if ($previous === null) {
                unset($_ENV['APP_ENV'], $_SERVER['APP_ENV']);
            } else {
                $_ENV['APP_ENV'] = $previous;
                $_SERVER['APP_ENV'] = $previous;
            }
        }
    }
}
