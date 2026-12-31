<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's own follow-ups, read as a list of their own.
 *
 * A follow-up belongs to the patient, not to the visit that happened to ask for it. It
 * used to be reachable only nested inside an appointment, so a follow-up whose visit was
 * cancelled disappeared from the patient's side entirely - the doctor asked them back,
 * the centre booked it, and there was nowhere to read either fact.
 */
final class PatientFollowUpListTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_patient_reads_a_follow_up_whose_visit_is_no_longer_live(): void
    {
        [$patient, $provider, $doctor, $appointment] = $this->bookedVisit();

        DB::table('follow_ups')->insert([
            'id' => 'fu-list-1',
            'provider_id' => $provider,
            'patient_id' => $patient,
            'appointment_id' => $appointment,
            'doctor_profile_id' => $doctor,
            'requested_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'due_on' => '2027-05-20',
            'note' => 'الجلسة التانية',
            'state' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The visit the ask hung off is cancelled, which is what took the row out of the
        // patient's sight when the only way to it was through that visit.
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'cancelled_by_provider']);

        $list = $this->getJson('/api/v1/me/follow-ups');

        $list->assertOk();
        $list->assertJsonPath('data.0.id', 'fu-list-1');
        $list->assertJsonPath('data.0.state', 'pending');
        $list->assertJsonPath('data.0.due_on', '2027-05-20');
        $list->assertJsonPath('data.0.note', 'الجلسة التانية');
        $list->assertJsonPath('data.0.booked_appointment_id', null);
        $list->assertJsonPath('data.0.booked_starts_at', null);
    }

    public function test_a_booked_follow_up_names_the_appointment_it_became(): void
    {
        [$patient, $provider, $doctor, $appointment] = $this->bookedVisit();
        $second = $this->secondVisit();

        DB::table('follow_ups')->insert([
            'id' => 'fu-list-2',
            'provider_id' => $provider,
            'patient_id' => $patient,
            'appointment_id' => $appointment,
            'doctor_profile_id' => $doctor,
            'requested_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'due_on' => '2027-05-20',
            'note' => null,
            'state' => 'booked',
            'booked_appointment_id' => $second,
            'booked_at' => now(),
            'booked_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $list = $this->getJson('/api/v1/me/follow-ups');

        $list->assertOk();
        $list->assertJsonPath('data.0.state', 'booked');
        $list->assertJsonPath('data.0.booked_appointment_id', $second);
        // The hour the desk booked, in the branch's own timezone - the same shape every
        // other patient payload carries.
        $list->assertJsonPath('data.0.booked_starts_at', (string) DB::table('appointments')->where('id', $second)->value('starts_at'));
        $list->assertJsonPath('data.0.branch_timezone', 'Africa/Cairo');
    }

    public function test_a_follow_up_the_desk_cancelled_is_not_the_patients_to_do(): void
    {
        [$patient, $provider, $doctor, $appointment] = $this->bookedVisit();

        DB::table('follow_ups')->insert([
            'id' => 'fu-list-3',
            'provider_id' => $provider,
            'patient_id' => $patient,
            'appointment_id' => $appointment,
            'doctor_profile_id' => $doctor,
            'requested_by_user_id' => DB::table('doctor_profiles')->where('id', $doctor)->value('user_id'),
            'due_on' => '2027-05-20',
            'state' => 'cancelled',
            'cancel_reason' => 'المريض مش محتاج',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $list = $this->getJson('/api/v1/me/follow-ups');

        $list->assertOk();
        $list->assertJsonCount(0, 'data');
    }

    /** One more visit for the same patient, so a booked follow-up has a visit to name. */
    private function secondVisit(): string
    {
        $provider = (string) DB::table('providers')->value('id');
        $patient = (string) DB::table('patients')->value('id');
        $branch = (string) DB::table('branches')->where('provider_id', $provider)->value('id');
        $offering = (string) DB::table('doctor_service_branches')->where('provider_id', $provider)->value('id');
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-05-25 09:00:00');

        $created = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'follow-up-list-2']);

        $created->assertCreated();

        return (string) $created->json('appointment_id');
    }

    /**
     * One booked visit, owned by a signed-in patient.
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
        ], ['Idempotency-Key' => 'follow-up-list-1']);

        $created->assertCreated();

        return [$patient, $provider, $doctor, (string) $created->json('appointment_id')];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('follow-up-list-test')->plainTextToken);
    }
}
