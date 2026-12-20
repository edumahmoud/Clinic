<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use App\Livewire\ReceptionBooking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A branch desk books into its own branch.
 *
 * The booking screen took no branch at all: the capability was asked for the centre, so
 * a branch receptionist was refused the page the desk links to, and a member with the
 * centre-wide capability was never checked against a branch. The branch is now part of
 * the question and part of the list of services.
 */
final class DeskBranchScopeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_screen_is_opened_for_a_branch_and_only_offers_that_branch(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeBranch($provider, 'ONE');
        $second = $this->makeBranch($provider, 'TWO');
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);

        $here = $this->makeOffering($provider, $first, $doctor, $service);
        $elsewhere = $this->makeOffering($provider, $second, $doctor, $service);

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->actingAs(User::query()->findOrFail($member));

        Livewire::test(ReceptionBooking::class, ['provider' => $provider, 'branch' => $first])
            ->assertOk()
            ->assertSet('branch', $first)
            ->assertViewHas('offerings', static function (array $offerings) use ($here, $elsewhere): bool {
                $ids = array_column($offerings, 'id');

                return in_array($here, $ids, true) && ! in_array($elsewhere, $ids, true);
            });
    }

    public function test_a_member_without_the_capability_is_refused_the_screen(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);

        $stranger = $this->makeUser();
        $this->makeMembership($provider, $stranger);
        $this->actingAs(User::query()->findOrFail($stranger));

        Livewire::test(ReceptionBooking::class, ['provider' => $provider, 'branch' => $branch])
            ->assertForbidden();
    }
}
