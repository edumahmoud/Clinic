<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\OfferingAddress;
use App\Support\ProviderSlug;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The centre's address is its name, not its identifier.
 *
 * The screens named the centre by UUID, and a UUID in the address bar is a link nobody
 * can read, retype or remember. The address now carries the centre's own name in Latin
 * letters; an address that still carries the UUID is answered with the readable one, so
 * every link already written keeps working.
 */
final class CentreSlugTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        ProviderSlug::flush();
    }

    public function test_the_centre_gets_a_readable_address_from_its_own_name(): void
    {
        $provider = $this->makeProvider();

        $this->assertSame('fixture-clinic', ProviderSlug::of($provider));
    }

    public function test_an_address_written_before_the_slug_still_opens_the_screen(): void
    {
        $context = $this->context();

        $this->actingAs(User::query()->findOrFail($context['desk_user']));

        $this->get('/app/desk/'.$context['provider'].'/'.$context['branch'])->assertOk();
    }

    public function test_the_readable_address_opens_the_screen(): void
    {
        $context = $this->context();

        $this->actingAs(User::query()->findOrFail($context['desk_user']));

        $this->get('/app/desk/fixture-clinic/'.$context['branch'])->assertOk();
    }

    public function test_the_screen_names_the_centre_and_never_prints_its_identifier(): void
    {
        $context = $this->context();

        $this->actingAs(User::query()->findOrFail($context['desk_user']));

        $page = (string) $this->get('/app/desk/fixture-clinic/'.$context['branch'])->getContent();

        $this->assertStringNotContainsString($context['provider'], $page);
        $this->assertStringContainsString('fixture-clinic', $page);
    }

    public function test_a_visit_in_an_address_is_its_reference_and_an_old_uuid_still_lands(): void
    {
        $context = $this->context();

        // The record is clinical: the screen gives it to the visit's doctor and to a member
        // holding the clinical capability, and answers everyone else with a 404. This test
        // is about the two shapes of the address, so it reads as the doctor on the visit.
        $this->actingAs(User::query()->findOrFail($context['doctor_user']));

        $appointment = $this->makeAppointment(
            $context['provider'],
            $context['branch'],
            $context['offering'],
            $context['doctor'],
            $this->makePatient(),
            null,
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->utc()->toDateTimeString(),
            CarbonImmutable::now('Africa/Cairo')->addDays(2)->addMinutes(30)->utc()->toDateTimeString(),
        );

        $reference = (string) DB::table('appointments')->where('id', $appointment)->value('booking_reference');

        $this->get('/app/doctor/'.$context['provider'].'/appointments/'.$appointment.'/record')->assertOk();

        $this->get('/app/doctor/fixture-clinic/appointments/'.$reference.'/record')->assertOk();
    }

    public function test_a_doctors_week_is_addressed_as_the_place_it_is(): void
    {
        $context = $this->context();

        $manager = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $manager);
        $this->makeCapabilityGrant($context['provider'], $membership, 'staff');

        $this->actingAs(User::query()->findOrFail($manager));

        $parts = OfferingAddress::parts($context['provider'], $context['offering']);

        $this->assertNotNull($parts);
        $this->assertSame('fixture-clinic', $parts['provider']);
        $this->assertSame('consult', $parts['service']);
        $this->assertSame('main', $parts['branch']);

        $this->get(route('schedule', $parts))->assertOk();

        // The address this screen had before it had a name still lands on it.
        $this->get('/app/schedule/'.$context['provider'].'/'.$context['offering'])
            ->assertStatus(301)
            ->assertRedirect(route('schedule', $parts));
    }

    public function test_an_address_naming_no_centre_is_not_found(): void
    {
        $context = $this->context();

        $this->actingAs(User::query()->findOrFail($context['desk_user']));

        $this->get('/app/desk/no-such-centre/'.$context['branch'])->assertNotFound();
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $this->makeSchedule($provider, $offering, 1);

        // A doctor who works at the centre is a member of it, and the clinical screens
        // check that before they check who the visit belongs to.
        $doctorUser = (string) DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');
        $this->makeMembership($provider, $doctorUser);

        $desk = $this->makeUser();
        $membership = $this->makeMembership($provider, $desk);
        $this->makeCapabilityGrant($provider, $membership, 'operations');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'desk_user' => $desk,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'offering' => $offering,
            'service' => $service,
        ];
    }
}
