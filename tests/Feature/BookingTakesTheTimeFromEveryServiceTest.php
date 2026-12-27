<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Scheduling\Availability;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A booked time belongs to the doctor, not to the service it was booked through.
 *
 * The week is written for every service the doctor sells, so each one books its own
 * row and the visit carries the service it was sold as. What the patient sees is the
 * instant: once one service has it, the others show it taken instead of free.
 */
final class BookingTakesTheTimeFromEveryServiceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_booking_one_service_takes_the_time_from_the_other(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $first = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $second = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider, 'FOLLOWUP'));

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'staff');
        $this->authenticate($member);

        $day = CarbonImmutable::now('Africa/Cairo')->addDays(4);

        $this->postJson("/api/v1/providers/{$provider}/doctors/{$doctor}/branches/{$branch}/schedule", [
            'timezone' => 'Africa/Cairo',
            'rules' => [
                ['weekday' => $day->dayOfWeek, 'local_start' => '09:00', 'local_end' => '11:00'],
            ],
        ])->assertCreated();

        $from = $day->setTime(0, 0)->utc();
        $to = $day->setTime(23, 59)->utc();

        // A row per service is what lets a visit carry the service it was booked
        // on: two services, four times each.
        $this->assertSame(8, DB::table('appointment_slots')
            ->where('provider_id', $provider)
            ->whereBetween('starts_at', [$from->toDateTimeString(), $to->toDateTimeString()])
            ->count());

        $times = app(Availability::class)->timesFor($provider, $first, $from, $to);
        $this->assertSame(4, $times->count());
        $slotId = (string) $times->first()['id'];

        $patient = $this->makePatient();
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $patient)->update(['user_id' => $patientUser]);
        $this->authenticate($patientUser);

        $this->postJson('/api/v1/appointments', [
            'slot_id' => $slotId,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'one-grid-1'])->assertCreated();

        // The other service reads the same grid, so the time it just lost is gone
        // from its free times and named as taken instead.
        $bookedAt = (string) $times->first()['starts_at'];
        $after = app(Availability::class)->timesFor($provider, $second, $from, $to);
        $free = $after->where('state', Availability::STATE_AVAILABLE);

        $this->assertSame(3, $free->count(), 'the other service loses the time too');
        $this->assertNotContains($bookedAt, $free->pluck('starts_at')->all());
        $this->assertSame('booked', (string) $after->firstWhere('starts_at', $bookedAt)['state']);
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('one-grid-test')->plainTextToken);
    }
}
