<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Types\VisitOnItsDay;
use App\Notifications\VisitDayNotices;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The morning of the visit: once, in the branch's clock, and not for a visit booked today.
 */
final class VisitDayNoticeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_that_is_today_is_told_once_after_the_morning_hour(): void
    {
        [$appointment, $patientUser] = $this->visitTomorrowAtTen();

        $early = (new VisitDayNotices)->sendDue(CarbonImmutable::parse('2026-12-26 07:00:00', 'Africa/Cairo')->utc());
        $this->assertSame([], $early);

        $morning = (new VisitDayNotices)->sendDue(CarbonImmutable::parse('2026-12-26 09:00:00', 'Africa/Cairo')->utc());
        $this->assertSame([$appointment], $morning);

        $again = (new VisitDayNotices)->sendDue(CarbonImmutable::parse('2026-12-26 09:10:00', 'Africa/Cairo')->utc());
        $this->assertSame([], $again);

        $event = DB::table('outbox_events')->where('event_type', 'appointment.on_its_day')->first();
        $this->assertNotNull($event);
        $this->assertSame([$patientUser], json_decode((string) $event->recipients, true));

        // The words the patient reads: the clock the rest of the messages use - twelve
        // hours with the Arabic marker - and not the stored `H:i` column, which said
        // «12:00» for a visit at noon.
        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $event->payload, true);
        $words = (new VisitOnItsDay)->render($payload, 'ar');

        $this->assertSame('زيارتك اليوم', $words['title']);
        $this->assertStringStartsWith('12:00 م · ', $words['body']);
    }

    public function test_a_visit_booked_today_for_today_is_not_told_it_is_today(): void
    {
        [$appointment] = $this->visitTomorrowAtTen();

        DB::table('appointments')->where('id', $appointment)->update([
            'starts_at' => '2026-12-26 09:30:00',
            'ends_at' => '2026-12-26 10:00:00',
            'created_at' => '2026-12-26 05:00:00',
        ]);

        $sent = (new VisitDayNotices)->sendDue(CarbonImmutable::parse('2026-12-26 09:00:00', 'Africa/Cairo')->utc());

        $this->assertSame([], $sent);
        $this->assertSame(0, DB::table('outbox_events')->where('event_type', 'appointment.on_its_day')->count());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function visitTomorrowAtTen(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        DB::table('appointments')->where('id', $appointment)->update([
            'status' => 'confirmed',
            'starts_at' => '2026-12-26 10:00:00',
            'ends_at' => '2026-12-26 10:30:00',
            'created_at' => '2026-12-20 09:00:00',
        ]);

        DB::table('branches')->where('id', $branch)->update(['timezone' => 'Africa/Cairo']);

        return [$appointment, $patientUser];
    }
}
