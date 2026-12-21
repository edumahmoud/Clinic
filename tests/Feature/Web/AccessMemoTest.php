<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Authorization\AccessCache;
use App\Authorization\ProviderAccess;
use App\Membership\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A request asks who may do what once.
 *
 * The gates, the middleware, the shell and the component all ask the same question
 * about the same person and clinic; each answer is kept for the request so the page
 * does not run the same three queries four times.
 */
final class AccessMemoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_workspace_answers_a_person_once(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $this->makeMembership($provider, $user);

        $workspace = app(Workspace::class);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $workspace->forUser($user);
        $firstRead = count(DB::getQueryLog());

        DB::flushQueryLog();
        $workspace->forUser($user);
        $secondRead = count(DB::getQueryLog());

        $this->assertGreaterThan(0, $firstRead);
        $this->assertSame(0, $secondRead);
    }

    public function test_a_grant_check_asks_the_database_once(): void
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $user);
        $this->makeCapabilityGrant($provider, $membershipId, 'operations');

        $access = new ProviderAccess($user);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $first = $access->hasCapability($provider, 'operations');
        $firstRead = count(DB::getQueryLog());

        DB::flushQueryLog();
        $second = $access->hasCapability($provider, 'operations');
        $secondRead = count(DB::getQueryLog());

        $this->assertTrue($first);
        $this->assertTrue($second);
        $this->assertGreaterThan(0, $firstRead);
        $this->assertSame(0, $secondRead);
    }

    public function test_a_write_to_the_grants_drops_what_the_request_knew(): void
    {
        $cache = app(AccessCache::class);
        $cache->memberships['a|b'] = true;

        $cache->flush();

        $this->assertSame([], $cache->memberships);
    }
}
