<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Where a doctor works and when he is free, as a patient asks it.
 *
 * The three answers a day can carry are not the same answer: a day the centre never
 * opened is not shown, a day whose every hour is taken is shown as full, and a day with
 * a free hour is shown with its hours.
 */
final class MarketplaceDoctorsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_sees_the_doctor_branch_the_next_slot_and_the_free_days(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/doctors?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]));

        $response->assertOk();
        $response->assertJsonPath('doctors.0.id', $context['doctor']);
        $response->assertJsonPath('doctors.0.has_schedule', true);
        $response->assertJsonPath('doctors.0.branches.0.branch_name', 'Fixture Branch');
        $response->assertJsonPath('doctors.0.branches.0.available_count', 1);
        $response->assertJsonPath('doctors.0.next_slot.starts_at', '2027-06-01 09:00:00.000000');
        $response->assertJsonPath('doctors.0.days.0.date', '2027-06-01');
        $response->assertJsonPath('doctors.0.days.0.available_count', 1);
        $response->assertJsonPath('doctors.0.days.0.state', 'open');
    }

    public function test_the_doctor_page_lists_the_free_hours_with_their_service_and_price(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]));

        $response->assertOk();
        $response->assertJsonPath('provider_id', $context['provider']);
        $response->assertJsonPath('days.0.date', '2027-06-01');
        $response->assertJsonPath('days.0.state', 'open');
        $response->assertJsonPath('days.0.slots.0.starts_at', '2027-06-01 09:00:00.000000');
        $response->assertJsonPath('days.0.slots.0.offering_id', $context['offering']);
        $response->assertJsonPath('days.0.slots.0.currency', 'EGP');
    }

    public function test_a_day_with_nothing_published_is_not_shown_at_all(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]));

        $response->assertOk();

        // One day has a slot and six have none: the six are counted, not listed, so a
        // screen full of empty rows is impossible.
        $response->assertJsonCount(1, 'days');
        $response->assertJsonPath('omitted.closed', 6);
    }

    public function test_a_day_whose_every_hour_is_taken_is_shown_as_fully_booked(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        DB::table('appointment_slots')->where('id', $context['slot'])->update(['status' => 'booked']);

        $response = $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-01',
        ]));

        $response->assertOk();
        $response->assertJsonCount(1, 'days');
        $response->assertJsonPath('days.0.state', 'fully_booked');
        $response->assertJsonPath('days.0.available_count', 0);
        $response->assertJsonCount(0, 'days.0.slots');
    }

    public function test_a_doctor_with_no_published_week_says_so_instead_of_showing_empty_days(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        DB::table('doctor_schedules')->where('provider_id', $context['provider'])->update(['status' => 'draft']);
        DB::table('appointment_slots')->where('provider_id', $context['provider'])->delete();

        $response = $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]));

        $response->assertOk();
        $response->assertJsonPath('has_schedule', false);
        $response->assertJsonCount(0, 'days');
        $response->assertJsonPath('omitted.no_published_week', 7);
    }

    public function test_a_doctor_with_no_active_offering_has_no_page(): void
    {
        $context = $this->context();
        $this->authenticate($this->makeUser());

        DB::table('doctor_service_branches')->where('id', $context['offering'])->update(['status' => 'retired']);

        $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?'.http_build_query([
            'from' => '2027-06-01',
            'to' => '2027-06-07',
        ]))->assertNotFound();
    }

    public function test_the_doctor_routes_require_a_token_and_a_sane_window(): void
    {
        $context = $this->context();

        $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/doctors?from=2027-06-01&to=2027-06-07')
            ->assertUnauthorized();

        $this->authenticate($this->makeUser());

        $this->getJson('/api/v1/marketplace/doctors/'.$context['doctor'].'?from=2027-06-30&to=2027-06-01')
            ->assertUnprocessable();
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('marketplace-doctors-test')->plainTextToken);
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

        // The doctor is placed in the branch, as the centre's settings would say: the
        // catalogue row alone does not put him there.
        $userId = (string) DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');
        $membershipId = $this->makeMembership($provider, $userId);
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'capability' => 'clinical',
            'source' => 'override',
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00.000000'),
        ];
    }
}
