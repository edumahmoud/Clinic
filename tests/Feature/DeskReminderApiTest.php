<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use App\Notifications\Outbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * «تذكير»: the desk reminds a patient of a visit he already has.
 *
 * The message carries the time, the branch and the doctor. One visit keeps one reminder
 * inside a short window, so a double tap does not spam the patient, and the authority is
 * the desk's own: the branch it works, not the doctor's act.
 */
final class DeskReminderApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_sends_one_reminder_and_the_second_tap_sends_nothing(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context);

        $this->postJson($this->base($context, $appointment).'/remind')
            ->assertOk()
            ->assertJsonPath('sent', true);

        $this->postJson($this->base($context, $appointment).'/remind')
            ->assertOk()
            ->assertJsonPath('sent', false)
            ->assertJsonPath('reason', 'reminder_recent');

        // One event, one notification: the second tap wrote nothing.
        $this->assertSame(1, DB::table('outbox_events')
            ->where('event_type', Outbox::DESK_REMINDER)
            ->where('aggregate_id', $appointment)
            ->count());
    }

    public function test_the_reminder_carries_the_time_the_branch_and_the_doctor(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context);
        $this->postJson($this->base($context, $appointment).'/remind')->assertOk();

        $payload = json_decode((string) DB::table('outbox_events')
            ->where('event_type', Outbox::DESK_REMINDER)
            ->where('aggregate_id', $appointment)
            ->value('payload'), true);

        $this->assertIsArray($payload);
        $this->assertNotSame('', (string) $payload['time']);
        $this->assertNotSame('', (string) $payload['branch_name']);
        $this->assertNotSame('', (string) $payload['doctor_name']);
        // And it is addressed to the patient's own account, not to the desk.
        $recipients = json_decode((string) DB::table('outbox_events')
            ->where('event_type', Outbox::DESK_REMINDER)
            ->where('aggregate_id', $appointment)
            ->value('recipients'), true);
        $this->assertIsArray($recipients);
        $this->assertContains($context['patient_user'], $recipients);
    }

    public function test_a_visit_that_is_over_is_not_reminded(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        DB::table('appointments')->where('id', $appointment)->update([
            'status' => 'completed',
        ]);

        $this->actingAsMember($context);

        $this->postJson($this->base($context, $appointment).'/remind')
            ->assertOk()
            ->assertJsonPath('sent', false)
            ->assertJsonPath('reason', 'visit_not_remindable');
    }

    public function test_a_member_without_the_operations_grant_cannot_remind(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        // Booking only: the desk that takes appointments is not the desk that works them.
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'booking');
        $this->authenticate($context['member']);

        $this->postJson($this->base($context, $appointment).'/remind')
            ->assertForbidden();
    }

    /** @param  array<string, string>  $context */
    private function base(array $context, string $appointment): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$appointment;
    }

    /** @param  array<string, string>  $context */
    private function book(array $context): string
    {
        $result = (app(BookingService::class))->book(
            $context['provider'],
            $context['slot'],
            $context['patient'],
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        return (string) $result->appointmentId;
    }

    /** @return array<string, string> */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $patientUser = $this->makeUser();

        $offering = (string) Str::uuid();
        DB::table('doctor_service_branches')->insert([
            'id' => $offering,
            'provider_id' => $provider,
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-07-01 09:00:00'),
            'patient' => $this->makePatient($patientUser),
            'patient_user' => $patientUser,
            'member' => $this->makeUser(),
        ];
    }

    /** @param  array<string, string>  $context */
    private function actingAsMember(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'booking');
        $this->authenticate($context['member']);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);
        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('desk-reminder-test')->plainTextToken);
    }
}
