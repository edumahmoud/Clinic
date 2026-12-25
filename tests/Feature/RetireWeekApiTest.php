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
 * Withdrawing a doctor's week.
 *
 * The centre publishes a week and must be able to take it back. What is already booked is
 * the patient's, not the week's, so it survives: the slot keeps its time and its service,
 * and only what was still on sale stops being offered.
 */
final class RetireWeekApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_retiring_a_week_stops_the_slots_and_keeps_the_booked_one(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $this->makeSchedule($provider, $offering);

        $future = \Carbon\CarbonImmutable::now('UTC')->addDays(3)->setTime(9, 0);
        $openSlot = $this->makeSlot($provider, $branch, $offering, 1, $future->format('Y-m-d H:i:s'));
        $bookedSlot = $this->makeSlot($provider, $branch, $offering, 1, $future->copy()->addHour()->format('Y-m-d H:i:s'));

        $patient = $this->makePatient();
        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            $bookedSlot,
            $future->copy()->addHour()->format('Y-m-d H:i:s'),
        );

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'staff');
        $this->authenticate($member);

        $answer = $this->deleteJson("/api/v1/providers/{$provider}/doctors/{$doctor}/availability");

        $answer->assertOk();
        $this->assertSame(1, (int) $answer->json('weeks_retired'));

        $this->assertSame('retired', DB::table('doctor_schedules')->where('provider_id', $provider)->value('status'));
        $this->assertSame('cancelled', DB::table('appointment_slots')->where('id', $openSlot)->value('status'));

        // The booked slot is untouched, and so is the visit on it.
        $this->assertSame('open', DB::table('appointment_slots')->where('id', $bookedSlot)->value('status'));
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointment)->value('status'));
        $this->assertSame($bookedSlot, DB::table('appointments')->where('id', $appointment)->value('slot_id'));
        $this->assertSame($offering, DB::table('appointments')->where('id', $appointment)->value('offering_id'));
    }

    public function test_a_member_without_the_staff_grant_cannot_retire_a_week(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $this->makeSchedule($provider, $offering);

        $member = $this->makeUser();
        $this->makeMembership($provider, $member);
        $this->authenticate($member);

        $this->deleteJson("/api/v1/providers/{$provider}/doctors/{$doctor}/availability")->assertForbidden();

        $this->assertSame('published', DB::table('doctor_schedules')->where('provider_id', $provider)->value('status'));
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('retire-week-test')->plainTextToken);
    }
}
