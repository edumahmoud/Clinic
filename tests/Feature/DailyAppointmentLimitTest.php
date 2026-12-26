<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingResult;
use App\Booking\BookingService;
use App\Models\User;
use App\Scheduling\DoctorAvailability;
use App\Services\ProviderCatalogue;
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

        $first = $this->book($context, $context['slots'][0]);
        $this->assertTrue($first->isSuccess(), 'first refused: '.$first->reason);

        $second = $this->book($context, $context['slots'][1]);
        $this->assertTrue($second->isSuccess(), 'second refused: '.$second->reason);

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

    public function test_a_day_of_the_week_names_its_own_number(): void
    {
        // The doctor's own cap is wide open; it is the Wednesday that is short.
        $context = $this->context(limit: null);
        $this->publishWeek($context, [3 => 2]);

        $first = $this->book($context, $context['slots'][0]);
        $this->assertTrue($first->isSuccess(), 'first refused: '.$first->reason);

        $second = $this->book($context, $context['slots'][1]);
        $this->assertTrue($second->isSuccess(), 'second refused: '.$second->reason);

        $third = $this->book($context, $context['slots'][2]);

        $this->assertSame('daily_limit_reached', $third->reason);
        $this->assertSame(2, DB::table('appointments')->count());
    }

    public function test_a_day_without_a_number_falls_back_to_the_doctors_cap(): void
    {
        $context = $this->context(limit: 1);
        $this->publishWeek($context, [3 => null]);

        $first = $this->book($context, $context['slots'][0]);
        $this->assertTrue($first->isSuccess(), 'first refused: '.$first->reason);
        $this->assertSame('daily_limit_reached', $this->book($context, $context['slots'][1])->reason);
    }

    public function test_a_days_own_number_counts_only_its_own_branch(): void
    {
        $context = $this->context(limit: null);

        // The same Wednesday in two branches: one visit in each, and the evening is the
        // second branch's so the two weeks do not claim the same hours.
        $this->publishWeek($context, [3 => 1]);

        $second = $this->makeBranch($context['provider'], 'SECOND');
        $secondOffering = $this->makeOffering($context['provider'], $second, $context['doctor'], $context['service']);
        $this->publishWeek($context, [3 => 1], $second, '18:00', '22:00');

        $first = $this->book($context, $context['slots'][0]);
        $this->assertTrue($first->isSuccess(), 'first refused: '.$first->reason);

        // The other branch has taken nobody yet, so its own one place is still free.
        $evening = $this->makeSlot($context['provider'], $second, $secondOffering, 1, '2027-09-01 18:00:00');
        $this->assertTrue($this->book($context, $evening)->isSuccess());

        // The first branch has taken its one visit, and the evening does not count there.
        $this->assertSame('daily_limit_reached', $this->book($context, $context['slots'][1])->reason);
    }

    public function test_the_week_read_carries_each_days_number(): void
    {
        $context = $this->context(limit: null);
        $this->publishWeek($context, [3 => 15]);

        $read = app(DoctorAvailability::class)->read($context['provider'], $context['doctor']);

        $numbers = [];

        foreach ($read['branches'] as $branch) {
            if ($branch['branch_id'] !== $context['branch']) {
                continue;
            }

            foreach ($branch['days'] as $day) {
                $numbers[(int) $day['weekday']] = $day['max_appointments'];
            }
        }

        $this->assertSame(15, $numbers[3]);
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

        // Publishing a week for the doctor himself is a staff write, and the doctor is on
        // the centre's staff through the membership the affiliation flow records.
        $doctorUser = DB::table('doctor_profiles')->where('id', $doctor)->value('user_id');
        $this->makeMembership($provider, (string) $doctorUser);

        $slots = [
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 09:00:00'),
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 10:00:00'),
            $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 11:00:00'),
        ];

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'offering' => $offering,
            'doctor' => $doctor,
            'slots' => $slots,
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /**
     * A week with the hours every day, and a number on the days that name one.
     *
     * @param  array{provider: string, doctor: string, branch: string, member: string}  $context
     * @param  array<int, int|null>  $perDay  weekday => how many visits that day takes
     */
    private function publishWeek(
        array $context,
        array $perDay,
        ?string $branch = null,
        string $start = '09:00',
        string $end = '17:00',
    ): void {
        $rules = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $rules[] = [
                'weekday' => $weekday,
                'local_start' => $start,
                'local_end' => $end,
                'max_appointments' => $perDay[$weekday] ?? null,
            ];
        }

        app(ProviderCatalogue::class)->publishWeek(
            $context['provider'],
            $context['doctor'],
            null,
            $branch ?? $context['branch'],
            $context['member'],
            'Africa/Cairo',
            $rules,
        );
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
