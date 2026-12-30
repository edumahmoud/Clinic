<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\AppointmentReminders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A reminder is sent once per visit and per interval, whatever the scheduler does.
 */
final class AppointmentRemindersTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, appointment: string, patient_user: string}
     */
    private function visit(int $hoursAhead, ?string $hours = null): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        if ($hours !== null) {
            DB::table('providers')->where('id', $provider)->update(['reminder_hours' => $hours]);
        }

        $starts = CarbonImmutable::now('UTC')->addHours($hoursAhead);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $starts->format('Y-m-d H:i:s'),
            $starts->addMinutes(30)->format('Y-m-d H:i:s'),
        );

        return compact('provider', 'appointment', 'patientUser');
    }

    public function test_the_day_before_reminder_is_sent_once(): void
    {
        $context = $this->visit(20);
        $reminders = app(AppointmentReminders::class);

        $first = $reminders->sendDue();
        $second = $reminders->sendDue();

        $this->assertCount(1, $first);
        $this->assertSame(24, $first[0]['hours']);
        $this->assertSame([], $second, 'A reminder is never sent twice.');

        $this->assertSame(1, DB::table('outbox_events')
            ->where('event_type', 'appointment.reminder')
            ->where('aggregate_id', $context['appointment'])
            ->count());
    }

    public function test_the_command_itself_queues_the_reminder_and_records_what_it_saw(): void
    {
        // The scheduler runs the command, not the class: a visit that is due has to
        // come out of `appointments:send-reminders` with a row in both tables.
        $context = $this->visit(20);

        $this->artisan('appointments:send-reminders')->assertSuccessful();

        $this->assertSame(1, DB::table('appointment_reminders')
            ->where('appointment_id', $context['appointment'])
            ->count());

        $this->assertSame(1, DB::table('outbox_events')
            ->where('event_type', 'appointment.reminder')
            ->where('aggregate_id', $context['appointment'])
            ->count());

        $seen = Cache::get(AppointmentReminders::LAST_RUN_KEY);
        $this->assertIsArray($seen);
        $this->assertSame('done', $seen['phase']);
        $this->assertSame(1, $seen['providers']);
        $this->assertSame(1, $seen['candidates']);
        $this->assertSame(1, $seen['sent']);
    }

    public function test_a_visit_inside_two_hours_gets_the_two_hour_reminder(): void
    {
        $context = $this->visit(1);

        $sent = app(AppointmentReminders::class)->sendDue();

        $this->assertCount(1, $sent);
        $this->assertSame(2, $sent[0]['hours']);

        /** @var object{payload: string, recipients: string} $event */
        $event = DB::table('outbox_events')
            ->where('event_type', 'appointment.reminder')
            ->where('aggregate_id', $context['appointment'])
            ->first(['payload', 'recipients']);

        $payload = json_decode((string) $event->payload, true);
        $recipients = json_decode((string) $event->recipients, true);

        // The reminder says which visit it is about, so the app can open it.
        $this->assertArrayHasKey('booking_reference', $payload);
        $this->assertArrayHasKey('branch_name', $payload);
        $this->assertArrayHasKey('doctor_name', $payload);
        $this->assertSame([$context['patientUser']], $recipients);
    }

    public function test_a_centre_that_turned_reminders_off_sends_none(): void
    {
        $this->visit(1, '[]');

        $this->assertSame([], app(AppointmentReminders::class)->sendDue());
    }
}
