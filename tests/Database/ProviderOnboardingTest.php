<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Authorization\ProviderAccess;
use App\Services\ProviderOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

final class ProviderOnboardingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_registering_a_provider_creates_the_provider_membership_and_supervisor_grant(): void
    {
        $user = $this->makeUser();

        $providerId = (new ProviderOnboarding)->register($user, [
            'provider_type' => 'clinic',
            'legal_name' => 'New Clinic LLC',
            'display_name' => 'New Clinic',
        ]);

        $this->assertSame(1, DB::table('providers')->where('id', $providerId)->count());
        $this->assertSame('pending', DB::table('providers')->where('id', $providerId)->value('status'));
        $this->assertSame(1, DB::table('provider_memberships')->where('provider_id', $providerId)->where('user_id', $user)->count());

        $access = new ProviderAccess($user);
        $this->assertTrue($access->hasRole($providerId, 'provider_supervisor'));
    }

    public function test_the_first_supervisor_cannot_reach_another_providers_data(): void
    {
        $user = $this->makeUser();
        $otherProvider = $this->makeProvider();

        $providerId = (new ProviderOnboarding)->register($user, [
            'provider_type' => 'clinic',
            'legal_name' => 'New Clinic LLC',
            'display_name' => 'New Clinic',
        ]);

        $access = new ProviderAccess($user);

        $this->assertTrue($access->isMember($providerId));
        $this->assertFalse($access->isMember($otherProvider));
    }

    public function test_a_failed_insert_leaves_no_partial_provider(): void
    {
        $user = $this->makeUser();
        $before = DB::table('providers')->count();

        try {
            (new ProviderOnboarding)->register($user, [
                'provider_type' => 'clinic',
                'legal_name' => 'Bad Clinic LLC',
                'display_name' => 'Bad Clinic',
                'country_code' => 'EGY', // violates the two-letter CHECK constraint
            ]);
            $this->fail('The provider insert should have failed the country code constraint.');
        } catch (\Throwable) {
            // expected
        }

        $this->assertSame($before, DB::table('providers')->count());
    }
}
