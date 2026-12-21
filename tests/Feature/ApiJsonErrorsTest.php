<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * An API call is answered in JSON even when the caller forgot to say so.
 *
 * A client that sends no `Accept` header is still talking to the API, and a 500 HTML page
 * in place of a 401 is a client that cannot tell an expired session from a broken server.
 * The rule covers the prefix the application serves itself (`api/v1`) and the bare `v1`
 * paths Vercel rewrites to before the request arrives.
 */
final class ApiJsonErrorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_unauthenticated_call_is_json_without_an_accept_header(): void
    {
        $response = $this->get('/api/v1/me/memberships');

        $response->assertStatus(401);
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_an_unauthenticated_call_is_json_with_an_accept_header(): void
    {
        $response = $this->withHeaders(['Accept' => 'application/json'])->get('/api/v1/me/memberships');

        $response->assertStatus(401);
        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_the_bare_v1_path_is_json_too_which_is_what_vercel_sends(): void
    {
        // On Vercel the platform strips the prefix, so the same call arrives as /v1/... .
        // Whatever the application answers there - here, a 404 for a path this host does
        // not serve - it answers in JSON, never as an HTML error page.
        $response = $this->get('/v1/me/memberships');

        $this->assertStringContainsString('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_a_web_page_still_gets_html(): void
    {
        // The rule must not turn the site's own pages into JSON.
        $response = $this->get('/');

        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
    }
}
