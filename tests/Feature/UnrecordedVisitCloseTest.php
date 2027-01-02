<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\UnrecordedVisits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The visit nobody recorded, closed by the clock.
 *
 * The centre sets the window in `providers.no_show_after_minutes`; null means the end of
 * its own working day. What must hold whatever the setting: a visit inside its window is
 * left alone, a visit past it is closed once, and the record says the platform closed it.
 */
final class UnrecordedVisitCloseTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_past_its_window_is_closed_once_as_a_no_show(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update(['no_show_after_minutes' => 60]);

        $ended = CarbonImmutable::now('UTC')->subHours(3);
        $appointment = $this->visit($centre, $ended);

        $visits = app(UnrecordedVisits::class);

        $this->assertSame([$appointment], $visits->closeDue());
        $this->assertSame('no_show', DB::table('appointments')->where('id', $appointment)->value('status'));

        $history = DB::table('appointment_status_history')
            ->where('appointment_id', $appointment)
            ->orderByDesc('occurred_at')
            ->first();

        $this->assertSame('system', (string) $history->actor_role);
        $this->assertSame(UnrecordedVisits::REASON, (string) $history->reason);
        $this->assertNull($history->actor_user_id);

        // The sweep runs again a few minutes later, as it will in production: there is
        // nothing left to close, and nothing is written twice.
        $this->assertSame([], $visits->closeDue());
        $this->assertSame(1, DB::table('appointment_status_history')->where('appointment_id', $appointment)->count());
    }

    public function test_a_visit_inside_its_window_is_left_alone(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update(['no_show_after_minutes' => 60]);

        $appointment = $this->visit($centre, CarbonImmutable::now('UTC')->subMinutes(30));

        $this->assertSame([], app(UnrecordedVisits::class)->closeDue());
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_without_a_setting_the_centre_working_day_is_the_window(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update([
            'no_show_after_minutes' => null,
            'opening_hours' => json_encode([
                'sat' => ['open' => '09:00', 'close' => '17:00'],
                'sun' => ['open' => '09:00', 'close' => '17:00'],
                'mon' => ['open' => '09:00', 'close' => '17:00'],
                'tue' => ['open' => '09:00', 'close' => '17:00'],
                'wed' => ['open' => '09:00', 'close' => '17:00'],
                'thu' => ['open' => '09:00', 'close' => '17:00'],
                'fri' => ['open' => '09:00', 'close' => '17:00'],
            ]),
        ]);

        // Yesterday, not today: the transition behind the sweep checks the visit against the
        // real clock, so a visit dated later today cannot be closed while the test runs in
        // the morning - which made this test pass all evening and fail after midnight.
        $cairo = CarbonImmutable::now('Africa/Cairo')->subDay();
        $appointment = $this->visit($centre, $cairo->setTime(14, 0)->setTimezone('UTC'));

        $visits = app(UnrecordedVisits::class);

        // Four o'clock, two hours before the centre shuts: the desk still has time.
        $this->assertSame([], $visits->closeDue($cairo->setTime(16, 0)->setTimezone('UTC')));
        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointment)->value('status'));

        // Six o'clock: the day is over and nobody said the patient came.
        $this->assertSame([$appointment], $visits->closeDue($cairo->setTime(18, 0)->setTimezone('UTC')));
        $this->assertSame('no_show', DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_somebody_already_recorded_is_not_touched(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update(['no_show_after_minutes' => 0]);

        $appointment = $this->visit($centre, CarbonImmutable::now('UTC')->subHour());
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'completed']);

        $this->assertSame([], app(UnrecordedVisits::class)->closeDue());
        $this->assertSame('completed', DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_the_desk_checked_in_is_closed_with_its_own_reason(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update(['no_show_after_minutes' => 60]);

        $appointment = $this->visit($centre, CarbonImmutable::now('UTC')->subHours(3));
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'checked_in']);

        $visits = app(UnrecordedVisits::class);

        // The patient arrived and nobody took him in: the visit cannot sit at checked_in
        // for ever, still in the doctor's unfinished list and counted nowhere.
        $this->assertSame([$appointment], $visits->closeDue());
        $this->assertSame('no_show', DB::table('appointments')->where('id', $appointment)->value('status'));

        $history = DB::table('appointment_status_history')
            ->where('appointment_id', $appointment)
            ->orderByDesc('occurred_at')
            ->first();

        $this->assertSame('system', (string) $history->actor_role);
        $this->assertSame(UnrecordedVisits::REASON_CHECKED_IN, (string) $history->reason);
        $this->assertNull($history->actor_user_id);

        // Once, not twice: the next sweep finds it at no_show and leaves it.
        $this->assertSame([], $visits->closeDue());
        $this->assertSame(1, DB::table('appointment_status_history')->where('appointment_id', $appointment)->count());
    }

    public function test_a_visit_the_doctor_started_and_never_finished_is_closed_the_same_way(): void
    {
        $centre = $this->centre();
        DB::table('providers')->where('id', $centre['provider'])->update(['no_show_after_minutes' => 60]);

        $appointment = $this->visit($centre, CarbonImmutable::now('UTC')->subHours(2));
        DB::table('appointments')->where('id', $appointment)->update(['status' => 'in_progress']);

        $this->assertSame([$appointment], app(UnrecordedVisits::class)->closeDue());
        $this->assertSame('no_show', DB::table('appointments')->where('id', $appointment)->value('status'));

        $this->assertSame(
            UnrecordedVisits::REASON_CHECKED_IN,
            (string) DB::table('appointment_status_history')
                ->where('appointment_id', $appointment)
                ->orderByDesc('occurred_at')
                ->value('reason'),
        );
    }

    /** @return array{provider: string, branch: string, doctor: string, offering: string, patient: string} */
    private function centre(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor, $branch);
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        return compact('provider', 'branch', 'doctor', 'offering', 'patient');
    }

    /**
     * A confirmed visit that ended at the given instant.
     *
     * @param  array{provider: string, branch: string, doctor: string, offering: string, patient: string}  $centre
     */
    private function visit(array $centre, CarbonImmutable $endedAt): string
    {
        return $this->makeAppointment(
            $centre['provider'],
            $centre['branch'],
            $centre['offering'],
            $centre['doctor'],
            $centre['patient'],
            null,
            $endedAt->subMinutes(30)->format('Y-m-d H:i:s'),
            $endedAt->format('Y-m-d H:i:s'),
        );
    }
}
