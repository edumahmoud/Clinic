<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The day the doctor asked the patient to come back, on the patient's own visit.
 *
 * The doctor sets the day and the reason; the call centre turns it into a booking. Until
 * now only the centre could read it, so the patient's app had a «المتابعة» screen with
 * nothing behind it. The visit now carries the ask, and a withdrawn ask does not travel:
 * a card that still said "come back on the 4th" would send a patient to a day nobody
 * expects them on.
 */
final class PatientFollowUpTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_patient_reads_the_day_the_doctor_asked_them_to_come_back(): void
    {
        [$patient, $provider, $doctor, $appointment] = $this->bookedVisit();

        DB::table('follow_ups')->insert([
            'id' => 'fu-1',
            'provider_id' => $provider,
            'patient_id' => $patient,
            'appointment_id' => $appointment,
            'doctor_profile_id' => $doctor,
            // The visit's own doctor is the one who asked.
            'requested_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'due_on' => '2027-05-20',
            'note' => 'الجلسة التانية',
            'state' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $list = $this->getJson('/api/v1/me/appointments');
        $list->assertOk();
        $list->assertJsonPath('data.0.follow_up.due_on', '2027-05-20');
        $list->assertJsonPath('data.0.follow_up.note', 'الجلسة التانية');
        $list->assertJsonPath('data.0.follow_up.state', 'pending');
    }

    public function test_a_follow_up_the_desk_cancelled_does_not_travel(): void
    {
        [$patient, $provider, $doctor, $appointment] = $this->bookedVisit();

        DB::table('follow_ups')->insert([
            'id' => 'fu-2',
            'provider_id' => $provider,
            'patient_id' => $patient,
            'appointment_id' => $appointment,
            'doctor_profile_id' => $doctor,
            // The visit's own doctor is the one who asked.
            'requested_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'due_on' => '2027-05-20',
            'note' => 'مراجعة',
            'state' => 'cancelled',
            'cancel_reason' => 'المريض مسافر',
            'cancelled_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $list = $this->getJson('/api/v1/me/appointments');
        $list->assertOk();
        $list->assertJsonPath('data.0.follow_up', null);
    }

    public function test_a_visit_the_doctor_did_not_ask_about_carries_no_follow_up(): void
    {
        $this->bookedVisit();

        $list = $this->getJson('/api/v1/me/appointments');
        $list->assertOk();
        $list->assertJsonPath('data.0.follow_up', null);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        // The guard caches the user it resolved, so a second account inside one test
        // would still be answering as the first.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('follow-up-api-test')->plainTextToken);
    }

    /**
     * One booked visit, owned by a signed-in patient, ready for a follow-up to be written
     * on it.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    private function bookedVisit(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-05-04 09:00:00');
        $this->makeSchedule($provider, $offering, 1);

        $patient = $this->makePatient();
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $patient)->update(['user_id' => $patientUser]);

        $this->authenticate($patientUser);

        $created = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'follow-up-1']);

        $created->assertCreated();

        return [$patient, $provider, $doctor, (string) $created->json('appointment_id')];
    }
}
