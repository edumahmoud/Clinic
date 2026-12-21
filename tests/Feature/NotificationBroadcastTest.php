<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Broadcast;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The manager's own message: an audience, a preview, and a log that is a fact.
 */
final class NotificationBroadcastTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /**
     * @return array{provider: string, branch: string, patient_user: string, doctor_user: string, staff_user: string}
     */
    private function centre(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $staffUser = $this->makeUser();
        $membership = $this->makeMembership($provider, $staffUser);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $starts = CarbonImmutable::now('UTC')->addDays(2);
        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $starts->format('Y-m-d H:i:s'),
            $starts->addMinutes(30)->format('Y-m-d H:i:s'),
        );

        return [
            'provider' => $provider,
            'branch' => $branch,
            'patient_user' => $patientUser,
            'doctor_user' => $doctorUser,
            'staff_user' => $staffUser,
        ];
    }

    public function test_the_staff_audience_reaches_the_desk_and_not_the_patients(): void
    {
        $centre = $this->centre();
        $broadcast = app(Broadcast::class);

        $audience = $broadcast->audience($centre['provider'], 'staff');

        $this->assertContains($centre['staff_user'], $audience);
        $this->assertNotContains($centre['patient_user'], $audience);
    }

    public function test_a_sent_message_is_logged_with_its_count(): void
    {
        $centre = $this->centre();

        $result = app(Broadcast::class)->send(
            $centre['provider'],
            $centre['staff_user'],
            'إغلاق الجمعة',
            'المركز مغلق يوم الجمعة القادم.',
            'all',
        );

        $this->assertGreaterThanOrEqual(2, $result['recipients']);

        $log = DB::table('notification_broadcasts')->where('id', $result['broadcast_id'])->first();
        $this->assertNotNull($log);
        $this->assertSame($result['recipients'], (int) $log->recipient_count);
        $this->assertSame('all', (string) $log->audience);
        $this->assertSame($centre['staff_user'], (string) $log->actor_user_id);

        $this->assertSame(1, DB::table('outbox_events')->where('event_type', 'message.broadcast')->count());
    }

    public function test_the_appointments_audience_takes_only_the_visits_in_the_range(): void
    {
        $centre = $this->centre();
        $broadcast = app(Broadcast::class);

        $inside = $broadcast->audience($centre['provider'], 'appointments', [
            'from' => CarbonImmutable::now('UTC')->toDateString(),
            'to' => CarbonImmutable::now('UTC')->addDays(7)->toDateString(),
        ]);

        $outside = $broadcast->audience($centre['provider'], 'appointments', [
            'from' => CarbonImmutable::now('UTC')->addDays(30)->toDateString(),
            'to' => CarbonImmutable::now('UTC')->addDays(40)->toDateString(),
        ]);

        $this->assertContains($centre['patient_user'], $inside);
        $this->assertSame([], $outside);
    }
}
