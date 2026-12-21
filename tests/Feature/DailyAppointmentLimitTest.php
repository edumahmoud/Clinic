<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * How many visits a doctor will take in one day.
 *
 * The limit is per doctor and per branch-local calendar day: the same day the guard
 * row is keyed by. A place freed by a cancellation is a place, so a cancelled
 * appointment stops counting.
 */
final class DailyAppointmentLimitTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_third_booking_of_the_day_is_refused(): void
    {
        $context = $this->context(limit: 2);

        $this->assertTrue($this->book($context, $context['slots'][0])->isSuccess());
        $this->assertTrue($this->book($context, $context['slots'][1])->isSuccess());

        $third = $this->book($context, $context['slots'][2]);

        $this->assertFalse($third->isSuccess());
        $this->assertSame('daily_limit_reached', $third->reason);
        $this->assertSame(409, $third->httpStatus());
        $this->assertSame(2, DB::table('appointments')->count());
    }

    public function test_another_day_is_not_affected_by_a_full_day(): void
    {
        $context = $this->context(limit: 1);

        $this->assertTrue($this->book($context, $context['slots'][0])->isSuccess());
        $this->assertSame('daily_limit_reached', $this->book($context, $context['slots'][1])->reason);

        // The next morning in the same branch.
        $tomorrow = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-02 09:00:00');
        $this->assertTrue($this->book($context, $tomorrow)->isSuccess());
    }

    public function test_a_cancelled_appointment_frees_its_place(): void
    {
        $context = $this->context(limit: 1);

        $first = $this->book($context, $context['slots'][0]);
        $this->assertTrue($first->isSuccess());
        $this->assertSame('daily_limit_reached', $this->book($context, $context['slots'][1])->reason);

        DB::table('appointments')->where('id', $first->appointmentId)->update(['status' => 'cancelled_by_patient']);

        $this->assertTrue($this->book($context, $context['slots'][1])->isSuccess());
    }

    public function test_the_day_is_the_branch_day_not_the_utc_day(): void
    {
        $context = $this->context(limit: 1);

        // A branch in Dubai (UTC+4, no daylight saving), so the arithmetic is fixed:
        // 19:00 UTC is 23:00 locally, 19:30 UTC is 23:30 (same local day), and
        // 20:30 UTC is 00:30 the next day. All three share the UTC date 2027-09-03.
        DB::table('branches')->where('id', $context['branch'])->update(['timezone' => 'Asia/Dubai']);

        $evening = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-03 19:00:00');
        $sameLocalDay = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-03 19:30:00');
        $afterMidnight = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-09-03 20:30:00');

        $this->assertTrue($this->book($context, $evening)->isSuccess());

        // Same local day: refused, although the UTC date is the same for both.
        $this->assertSame('daily_limit_reached', $this->book($context, $sameLocalDay)->reason);

        // Next local day: allowed, although the UTC date is still the same.
        $this->assertTrue($this->book($context, $afterMidnight)->isSuccess());
    }

    public function test_a_doctor_without_a_limit_is_not_limited(): void
    {
        $context = $this->context(limit: null);

        $this->assertTrue($this->book($context, $context['slots'][0])->isSuccess());
        $this->assertTrue($this->book($context, $context['slots'][1])->isSuccess());
        $this->assertTrue($this->book($context, $context['slots'][2])->isSuccess());
    }

    public function test_the_doctor_sets_the_limit_through_their_own_route(): void
    {
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);

        $this->authenticate($doctorUser);

        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 4])
            ->assertOk()
            ->assertJsonPath('doctor.daily_appointment_limit', 4);

        $this->assertSame(4, (int) DB::table('doctor_profiles')->where('id', $doctor)->value('daily_appointment_limit'));

        // Null clears it, and an impossible value is refused.
        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => 0])->assertUnprocessable();
        $this->patchJson('/api/v1/me/doctor', ['daily_appointment_limit' => null])
            ->assertOk()
            ->assertJsonPath('doctor.daily_appointment_limit', null);

        $this->assertNull(DB::table('doctor_profiles')->where('id', $doctor)->value('daily_appointment_limit'));
    }

    /**
     * @return array{provider: string, branch: string, offering: string, doctor: string, slots: array<int, string>, patient: string, member: string}
     */
    private function context(?int $limit): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        DB::table('doctor_profiles')->where('id', $doctor)->update(['daily_appointment_limit' => $limit]);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $slots = [
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 09:00:00'),
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 10:00:00'),
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 11:00:00'),
        ];

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'doctor' => $doctor,
            'slots' => $slots,
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /**
     * @param  array{provider: string, patient: string, member: string}  $context
     */
    private function book(array $context, string $slotId): BookingResult
    {
        // One visit a day is the patient's rule; this suite is about the doctor's daily
        // limit, so each booking is a different patient.
        return app(BookingService::class)->book(
            $context['provider'],
            $slotId,
            $this->makePatient(),
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('daily-limit-test')->plainTextToken);
    }
}
