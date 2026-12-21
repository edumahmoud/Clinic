<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use App\Support\Display;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The link that puts a doctor on the marketplace.
 *
 * A doctor and a service on their own sell nothing: the app lists offerings, and an
 * offering names the doctor, the service and the branch, with the price and the length
 * the visit is cut at. The screen creates that row through the same service the API
 * uses, refuses a doctor who is not this clinic's, and says which doctors and services
 * are still not linked.
 */
final class OfferingLinkTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_manager_links_a_doctor_to_a_service_and_the_app_lists_it(): void
    {
        $context = $this->context();

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider']])
            ->set('offeringDoctor', $context['doctor'])
            ->set('offeringBranch', $context['branch'])
            ->set('offeringService', $context['service'])
            // The service's own price and length open the form, so the manager edits a
            // real number instead of typing one from memory.
            ->assertSet('offeringPrice', '250.00')
            ->assertSet('offeringDuration', '30')
            ->call('addOffering')
            ->assertSee(__('app.admin.offering_added'));

        $row = (array) DB::table('doctor_service_branches')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->where('provider_service_id', $context['service'])
            ->first();

        $this->assertNotEmpty($row);
        $this->assertSame($context['branch'], (string) $row['branch_id']);
        $this->assertSame(25000, (int) $row['price_minor']);
        $this->assertSame(30, (int) $row['duration_minutes']);
        $this->assertSame('instant', (string) $row['booking_mode']);
        $this->assertSame('pay_at_clinic', (string) $row['collection_policy']);
        $this->assertSame('active', (string) $row['status']);
    }

    public function test_the_price_the_manager_types_is_the_price_the_patient_sees(): void
    {
        $context = $this->context();

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider']])
            ->set('offeringDoctor', $context['doctor'])
            ->set('offeringBranch', $context['branch'])
            ->set('offeringService', $context['service'])
            ->set('offeringPrice', '300')
            ->set('offeringDuration', '45')
            ->call('addOffering')
            ->assertSee(__('app.admin.offering_added'));

        $row = (array) DB::table('doctor_service_branches')
            ->where('provider_id', $context['provider'])
            ->where('provider_service_id', $context['service'])
            ->first();

        $this->assertSame(30000, (int) $row['price_minor']);
        $this->assertSame(45, (int) $row['duration_minutes']);
    }

    public function test_the_whole_branch_switch_links_every_service_and_links_none_twice(): void
    {
        $context = $this->context();

        $screen = Livewire::test(ClinicAdmin::class, ['provider' => $context['provider']])
            ->set('offeringDoctor', $context['doctor'])
            ->set('offeringBranch', $context['branch'])
            ->set('offeringAllServices', true)
            ->call('addOffering')
            ->assertSee(__('app.admin.offerings_added', ['count' => Display::number(2)]));

        $this->assertSame(2, DB::table('doctor_service_branches')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->count());

        // A second press finds both of them linked and says so instead of writing again.
        $screen->call('addOffering')
            ->assertSee(__('app.admin.offerings_already_linked'));

        $this->assertSame(2, DB::table('doctor_service_branches')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->count());
    }

    public function test_a_doctor_from_another_clinic_cannot_be_linked(): void
    {
        $context = $this->context();

        // A doctor profile that belongs to somebody who is not on this clinic's team.
        $stranger = $this->makeDoctorProfile($this->makeUser());

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider']])
            ->set('offeringDoctor', $stranger)
            ->set('offeringBranch', $context['branch'])
            ->set('offeringService', $context['service'])
            ->call('addOffering')
            ->assertSee(__('app.admin.offering_refusals.doctor_not_found'));

        $this->assertSame(0, DB::table('doctor_service_branches')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $stranger)
            ->count());
    }

    public function test_the_screen_names_the_doctor_and_the_service_that_are_not_linked(): void
    {
        $context = $this->context();

        // The team page names the doctor nothing is linked to.
        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'team'])
            ->assertSee(__('app.admin.doctor_not_listed'));

        // The services page names the service nobody offers.
        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->assertSee(__('app.admin.service_not_listed'));

        // Once every service is linked, both notes are gone.
        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'team'])
            ->set('offeringDoctor', $context['doctor'])
            ->set('offeringBranch', $context['branch'])
            ->set('offeringAllServices', true)
            ->call('addOffering')
            ->assertDontSee(__('app.admin.doctor_not_listed'));

        Livewire::test(ClinicAdmin::class, ['provider' => $context['provider'], 'section' => 'services'])
            ->assertDontSee(__('app.admin.service_not_listed'));
    }

    public function test_a_plain_member_cannot_open_the_setup_screen(): void
    {
        $context = $this->context();

        // A member with no `staff` grant and no supervisor role: the setup is not theirs.
        $member = $this->makeUser();
        $this->makeMembership($context['provider'], $member);
        $this->actingAs(User::query()->findOrFail($member));

        $this->get(route('team'))->assertForbidden();
    }

    /**
     * One clinic with two services, one doctor on its team, and no offering yet.
     *
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);

        $service = $this->makeService($provider, 'CONSULT');
        $second = $this->makeService($provider, 'FOLLOWUP');

        foreach ([$service, $second] as $id) {
            DB::table('provider_services')->where('id', $id)->update([
                'list_price_minor' => 25000,
                'default_duration_minutes' => 30,
            ]);
        }

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $membership = $this->makeMembership($provider, $doctorUser);
        $this->makeAffiliation($provider, $doctor, $branch);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'doctor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $manager = $this->makeUser();
        $managerMembership = $this->makeMembership($provider, $manager);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $managerMembership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($manager));

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'second_service' => $second,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
        ];
    }
}
