<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A service says what it is: asked for directly, opened by a doctor on a plan, or the
 * optional follow-up charge. Its price and visit count belong to the centre.
 *
 * The speciality list is the centre's own too: a manager types a name once and the
 * next doctor is offered it, and a doctor added with a new name joins the list.
 */
final class ServiceKindTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    public function test_a_service_carries_its_kind_price_visits_and_description(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('serviceCode', 'hollywood')
            ->set('serviceNameAr', 'هوليوود سمايل')
            ->set('serviceNameEn', 'Hollywood smile')
            ->set('serviceDuration', 90)
            ->set('serviceKind', 'direct')
            ->set('servicePrice', '4500')
            ->set('serviceSessions', '2')
            ->set('serviceDescription', 'تبييض وعدسات')
            ->call('addService')
            ->assertSee(__('app.admin.service_added'));

        $service = (array) DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('service_code', 'HOLLYWOOD')
            ->first();

        $this->assertNotEmpty($service);
        $this->assertSame('direct', (string) $service['kind']);
        $this->assertSame(450000, (int) $service['list_price_minor']);
        $this->assertSame(2, (int) $service['default_sessions']);
        $this->assertSame('تبييض وعدسات', (string) $service['description_ar']);
    }

    public function test_a_treatment_item_needs_no_price_of_its_own(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('serviceCode', 'root-canal')
            ->set('serviceNameAr', 'حشو عصب')
            ->set('serviceNameEn', 'Root canal')
            ->set('serviceDuration', 60)
            ->set('serviceKind', 'treatment')
            ->set('serviceSessions', '3')
            ->call('addService')
            ->assertHasNoErrors();

        $service = (array) DB::table('provider_services')
            ->where('provider_id', $provider)
            ->where('service_code', 'ROOT-CANAL')
            ->first();

        $this->assertSame('treatment', (string) $service['kind']);
        $this->assertNull($service['list_price_minor']);
        $this->assertSame(3, (int) $service['default_sessions']);
    }

    public function test_a_service_refuses_a_kind_nobody_offers(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('serviceCode', 'magic')
            ->set('serviceNameAr', 'خدمة')
            ->set('serviceNameEn', 'Service')
            ->set('serviceDuration', 30)
            ->set('serviceKind', 'magic')
            ->call('addService')
            ->assertHasErrors('serviceKind');

        $this->assertSame(0, DB::table('provider_services')->where('provider_id', $provider)->count());
    }

    public function test_the_centre_names_a_speciality_and_a_doctor_carries_it(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('specialtyName', 'تقويم')
            ->call('addSpecialty')
            ->assertSee(__('app.admin.specialty_added'));

        $this->assertSame(
            1,
            DB::table('specialties')->where('provider_id', $provider)->where('name', 'تقويم')->count(),
        );

        // The same name twice is a stop, not a second row.
        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('specialtyName', 'تقويم')
            ->call('addSpecialty')
            ->assertSee(__('app.admin.specialty_exists'));

        $this->assertSame(1, DB::table('specialties')->where('provider_id', $provider)->count());

        // A doctor added with a new speciality name joins the list and carries it.
        Livewire::test(ClinicAdmin::class, ['provider' => $provider])
            ->set('memberName', 'Dr Nour')
            ->set('memberEmail', 'nour@clinic.test')
            ->set('memberPassword', 'TempPassword123!')
            ->set('memberRole', 'doctor')
            ->set('memberLicense', '12345')
            ->set('memberNewSpecialty', 'جراحة فم')
            ->call('addMember');

        $newId = DB::table('specialties')->where('provider_id', $provider)->where('name', 'جراحة فم')->value('id');
        $this->assertIsString($newId);

        $affiliation = DB::table('doctor_affiliations')->where('provider_id', $provider)->first();
        $this->assertNotNull($affiliation);
        $this->assertSame($newId, (string) $affiliation->specialty_id);
    }
}
