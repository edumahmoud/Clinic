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
 * The clinic's own catalogue writes, and the booking reference wherever a booking
 * appears. Each write is checked three ways: the happy path, a member of another
 * provider (403), and invalid input (422 or 404).
 */
final class CatalogueWriteApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_supervisor_builds_the_catalogue_and_generates_slots(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);

        $branch = $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'main', 'name' => 'Main branch', 'city' => 'Cairo', 'timezone' => 'Africa/Cairo',
        ]);
        $branch->assertCreated();
        $branchId = (string) $branch->json('branch_id');
        $this->assertSame('MAIN', DB::table('branches')->where('id', $branchId)->value('code'));

        $this->patchJson("/api/v1/providers/{$provider}/branches/{$branchId}", ['name' => 'Edited'])
            ->assertOk();
        $this->assertSame('Edited', DB::table('branches')->where('id', $branchId)->value('name'));

        $service = $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'consult', 'name_ar' => 'استشارة', 'name_en' => 'Consultation', 'booking_letter' => 'C', 'default_duration_minutes' => 30,
        ]);
        $service->assertCreated();
        $serviceId = (string) $service->json('service_id');

        $offering = $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branchId,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $serviceId,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'egp',
            'collection_policy' => 'pay_at_clinic',
        ]);
        $offering->assertCreated();
        $offeringId = (string) $offering->json('offering_id');

        $this->patchJson("/api/v1/providers/{$provider}/offerings/{$offeringId}", ['price_minor' => 30000])->assertOk();
        $this->assertSame(30000, (int) DB::table('doctor_service_branches')->where('id', $offeringId)->value('price_minor'));

        $rules = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $rules[] = ['weekday' => $weekday, 'local_start' => '09:00', 'local_end' => '12:00'];
        }

        $this->postJson("/api/v1/providers/{$provider}/offerings/{$offeringId}/schedule", [
            'timezone' => 'Africa/Cairo', 'rules' => $rules,
        ])->assertCreated()->assertJsonPath('version', 1);

        $from = now()->addDay()->toDateString();
        $to = now()->addDays(4)->toDateString();

        $slots = $this->postJson("/api/v1/providers/{$provider}/offerings/{$offeringId}/slots", ['from' => $from, 'to' => $to]);
        $slots->assertOk();
        $this->assertGreaterThan(0, (int) $slots->json('slots_written'));

        $count = DB::table('appointment_slots')->where('offering_id', $offeringId)->count();

        // Generation is idempotent: the same range again writes no new rows.
        $this->postJson("/api/v1/providers/{$provider}/offerings/{$offeringId}/slots", ['from' => $from, 'to' => $to])
            ->assertOk();

        $this->assertSame($count, DB::table('appointment_slots')->where('offering_id', $offeringId)->count());
    }

    public function test_an_offering_carries_the_service_name_it_sells(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $this->authenticate($this->supervisorFor($provider));

        $catalogue = $this->getJson('/api/v1/providers/'.$provider.'/services')->assertOk();

        // The screen prints the service by name. An offering that carries only an id
        // leaves it printing the word «خدمة» over every row.
        $row = collect((array) $catalogue->json('offerings'))->firstWhere('id', $offering);

        $this->assertNotNull($row, 'the offering is not in the catalogue read');
        $this->assertSame('استشارة', $row['service_name_ar']);
        $this->assertSame('Consultation', $row['service_name_en']);
        $this->assertSame('CONSULT', $row['service_code']);
        // No category was made for this service, so the field is null rather than absent:
        // a client can tell "not filed" from "the endpoint forgot to send it".
        $this->assertArrayHasKey('category_id', $row);
        $this->assertNull($row['category_id']);
        $this->assertArrayHasKey('category_name', $row);
    }

    public function test_another_provider_and_a_plain_member_cannot_write(): void
    {
        $provider = $this->makeProvider();
        $this->supervisorFor($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);

        $outsider = $this->supervisorFor($this->makeProvider());
        $this->authenticate($outsider);

        $this->postJson("/api/v1/providers/{$provider}/branches", ['code' => 'X', 'name' => 'X'])->assertForbidden();
        $this->postJson("/api/v1/providers/{$provider}/offerings/".Str::uuid().'/slots', [
            'from' => '2027-05-01', 'to' => '2027-05-02',
        ])->assertForbidden();

        $employee = $this->makeUser();
        $this->makeMembership($provider, $employee);
        $this->authenticate($employee);

        $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'X', 'name_ar' => 'x', 'name_en' => 'x', 'booking_letter' => 'X', 'default_duration_minutes' => 30,
        ])->assertForbidden();

        // The doctor profile is only reachable inside the provider that builds the
        // offering, so an id from nowhere is a 404 rather than a silent write.
        $this->authenticate($outsider);
        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'doctor_profile_id' => $doctor,
            'provider_service_id' => (string) Str::uuid(),
            'duration_minutes' => 30,
            'price_minor' => 1000,
        ])->assertForbidden();
    }

    public function test_an_offering_cannot_be_built_for_a_doctor_who_does_not_work_there(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $stranger = $this->makeDoctorProfile();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branch,
            'doctor_profile_id' => $stranger,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
        ])->assertStatus(422)->assertJsonPath('reason', 'doctor_not_affiliated');

        $this->assertSame(0, DB::table('doctor_service_branches')->count());
    }

    public function test_a_service_needs_a_letter_before_it_can_exist(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        // No letter, no service: the letter is what every reference of it starts with, and
        // a service without one cannot issue a reference the desk can read back.
        $answer = $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'X', 'name_ar' => 'x', 'name_en' => 'x', 'default_duration_minutes' => 30,
        ]);

        $answer->assertUnprocessable();
        $this->assertArrayHasKey('booking_letter', (array) $answer->json('errors'));
        $this->assertSame(0, DB::table('provider_services')->count());

        // A letter the centre already gave away is refused by name, not by a constraint.
        $first = (string) $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'X', 'name_ar' => 'x', 'name_en' => 'x',
            'booking_letter' => 'K', 'default_duration_minutes' => 30,
        ])->assertCreated()->json('service_id');

        $taken = $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'Y', 'name_ar' => 'y', 'name_en' => 'y',
            'booking_letter' => 'K', 'default_duration_minutes' => 30,
        ]);

        $taken->assertUnprocessable();
        $this->assertSame('letter_taken', $taken->json('reason'));
        $this->assertSame(1, DB::table('provider_services')->count());

        // And a letter, once given, cannot be cleared: that would leave the service
        // unable to mint a reference for the bookings the desk takes.
        $this->patchJson("/api/v1/providers/{$provider}/services/{$first}", ['booking_letter' => null])
            ->assertUnprocessable();

        $this->assertSame('K', (string) DB::table('provider_services')->where('id', $first)->value('booking_letter'));
    }

    public function test_bad_input_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson("/api/v1/providers/{$provider}/branches", ['name' => 'No code'])->assertUnprocessable();
        $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'X', 'name_ar' => 'x', 'name_en' => 'x', 'booking_letter' => 'X', 'default_duration_minutes' => 2,
        ])->assertUnprocessable();
        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'doctor_profile_id' => (string) Str::uuid(),
            'provider_service_id' => (string) Str::uuid(),
            'duration_minutes' => 30,
            'price_minor' => 1000,
        ])->assertNotFound();

        $offering = $this->makeOffering($provider, $this->makeBranch($provider), $this->makeDoctorProfile(), $this->makeService($provider));

        $this->postJson("/api/v1/providers/{$provider}/offerings/{$offering}/schedule", [
            'rules' => [['weekday' => 1, 'local_start' => '12:00', 'local_end' => '09:00']],
        ])->assertStatus(422);
    }

    public function test_an_offering_cannot_collect_online_yet(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'collection_policy' => 'online_required',
        ])->assertStatus(422)->assertJsonPath('reason', 'online_collection_not_available');

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $this->patchJson("/api/v1/providers/{$provider}/offerings/{$offering}", ['collection_policy' => 'online_required'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'online_collection_not_available');

        $this->assertSame('pay_at_clinic', DB::table('doctor_service_branches')->where('id', $offering)->value('collection_policy'));
    }

    public function test_an_offering_cannot_ask_for_approval_any_more(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'approval',
            'duration_minutes' => 30,
            'price_minor' => 25000,
        ])->assertStatus(422)->assertJsonPath('reason', 'approval_mode_retired');

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $this->patchJson("/api/v1/providers/{$provider}/offerings/{$offering}", ['booking_mode' => 'approval'])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'approval_mode_retired');

        $this->assertSame('instant', DB::table('doctor_service_branches')->where('id', $offering)->value('booking_mode'));
    }

    public function test_the_booking_reference_appears_on_every_appointment_response(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-08-02 09:00:00');

        $supervisor = $this->supervisorFor($provider);
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $this->authenticate($patientUser);

        $booking = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot, 'patient_id' => $patient,
        ], ['Idempotency-Key' => 'reference-1']);

        $booking->assertCreated();
        $reference = (string) $booking->json('booking_reference');
        $appointmentId = (string) $booking->json('appointment_id');

        $this->assertMatchesRegularExpression('/^[A-Z]-\\d{4,}$/', $reference);

        // Another patient pressing on the same time is still refused: the slot is
        // spoken for. (The first patient pressing again gets their own visit back,
        // which BookingApiTest covers.)
        $otherUser = $this->makeUser();
        $other = $this->makePatient($otherUser);
        $this->authenticate($otherUser);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot, 'patient_id' => $other,
        ], ['Idempotency-Key' => 'reference-2'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'slot_already_reserved');

        $this->authenticate($patientUser);

        $this->getJson('/api/v1/me/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.booking_reference', $reference);

        $this->getJson("/api/v1/me/appointments/{$appointmentId}")
            ->assertOk()
            ->assertJsonPath('appointment.booking_reference', $reference);

        $this->authenticate($supervisor);

        $this->getJson("/api/v1/providers/{$provider}/appointments")
            ->assertOk()
            ->assertJsonPath('data.0.booking_reference', $reference);

        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appointmentId}/check-in", [])
            ->assertOk()
            ->assertJsonPath('booking_reference', $reference);
    }

    public function test_a_price_edit_lands_on_the_row_that_was_edited(): void
    {
        $provider = $this->makeProvider();
        $first = $this->makeBranch($provider, 'ONE');
        $second = $this->makeBranch($provider, 'TWO');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $atFirst = $this->makeOffering($provider, $first, $doctor, $service);
        $atSecond = $this->makeOffering($provider, $second, $doctor, $service);

        $this->authenticate($this->supervisorFor($provider));

        $this->patchJson("/api/v1/providers/{$provider}/offerings/{$atSecond}", ['price_minor' => 31500])->assertOk();

        // The row the manager edited, and only that row: a price is the branch's own, and
        // the other branch keeps the number it was sold at.
        $this->assertSame(31500, (int) DB::table('doctor_service_branches')->where('id', $atSecond)->value('price_minor'));
        $this->assertSame(25000, (int) DB::table('doctor_service_branches')->where('id', $atFirst)->value('price_minor'));
    }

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

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('catalogue-write-test')->plainTextToken);
    }
}
