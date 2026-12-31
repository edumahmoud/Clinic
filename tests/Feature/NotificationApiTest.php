<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingChannels;
use App\Booking\BookingService;
use App\Models\User;
use App\Notifications\Outbox;
use App\Payments\ObligationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The outbox and the in-app inbox.
 *
 * The event is written in the same transaction as the change it describes, so a
 * rolled-back change leaves nothing to deliver. Delivery is idempotent: the same
 * outbox row dispatched twice produces one notification.
 */
final class NotificationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_booking_the_patient_made_themselves_is_their_own_record(): void
    {
        $context = $this->context();
        $this->authenticate($context['patient_user']);

        $booking = $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'notify-1']);

        $booking->assertCreated();

        // The patient booked from the app: no push at them - they are looking at the
        // «تم الحجز» screen - but the visit is their record, so the message is written
        // and waits for them in their list, with the reference and the time.
        $event = DB::table('outbox_events')->where('event_type', 'appointment.booked')->first();
        $this->assertNotNull($event);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $event->payload, true);
        $this->assertSame([$context['patient_user']], $payload['push_excluded'] ?? null);
        $this->assertSame([$context['patient_user']], json_decode((string) $event->recipients, true));

        $this->artisan('outbox:dispatch')->assertSuccessful();

        $this->getJson('/api/v1/me/notifications')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_a_rolled_back_booking_leaves_no_event(): void
    {
        $context = $this->context();

        try {
            DB::transaction(function () use ($context): void {
                // Taken on the phone line, which is the booking that does raise an event:
                // with no event to write the rollback would prove nothing.
                (app(BookingService::class))->book(
                    $context['provider'],
                    $context['slot'],
                    $context['patient'],
                    $context['patient_user'],
                    'notify-rollback',
                    BookingChannels::CALL_CENTER,
                    AppointmentHistory::PROVIDER,
                );
                throw new \RuntimeException('the request failed after the booking');
            });
        } catch (\RuntimeException) {
            // The transaction is gone, and so is everything it wrote.
        }

        $this->assertSame(0, DB::table('outbox_events')->count());
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_dispatching_twice_delivers_one_notification(): void
    {
        $context = $this->context();
        $this->authenticate($context['patient_user']);

        $appointmentId = (string) $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'notify-2'])->json('appointment_id');

        // A cancellation is news to both people; a new booking is not, so this is the
        // change the dispatcher is asked to deliver twice.
        $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', ['reason' => 'Travel plans changed'])
            ->assertOk();

        $this->artisan('outbox:dispatch')->assertSuccessful();

        $patient = DB::table('notifications')->where('user_id', $context['patient_user'])->count();
        $desk = DB::table('notifications')->where('user_id', $context['supervisor'])->count();

        $this->artisan('outbox:dispatch')->assertSuccessful();

        // The second sweep delivers nothing twice: the numbers do not move.
        $this->assertSame($patient, DB::table('notifications')->where('user_id', $context['patient_user'])->count());
        $this->assertSame($desk, DB::table('notifications')->where('user_id', $context['supervisor'])->count());
        $this->assertGreaterThan(0, $patient);
    }

    public function test_a_cancellation_the_patient_made_is_the_patients_and_not_the_managers(): void
    {
        $context = $this->context();
        $this->authenticate($context['patient_user']);

        $appointmentId = (string) $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'notify-3'])->json('appointment_id');

        $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', ['reason' => 'Travel plans changed'])
            ->assertOk();

        $this->artisan('outbox:dispatch')->assertSuccessful();

        $patient = $this->getJson('/api/v1/me/notifications?unread=1');
        $patient->assertOk();
        $patient->assertJsonPath('data.0.event_type', 'appointment.cancelled');
        $patient->assertJsonPath('data.0.payload.status', 'cancelled_by_patient');

        // The centre's own inbox is the centre's work: a patient who called off their
        // own visit is not news to the manager, and a copy of it in his list is a message
        // about somebody else's diary.
        $this->authenticate($context['supervisor']);

        $desk = $this->getJson('/api/v1/me/notifications?unread=1');
        $desk->assertOk();
        $this->assertNotContains('appointment.cancelled', array_column($desk->json('data'), 'event_type'));
    }

    public function test_the_inbox_is_the_callers_own_and_reading_it_is_private(): void
    {
        $context = $this->context();
        $this->authenticate($context['patient_user']);

        $appointmentId = (string) $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'notify-4'])->json('appointment_id');

        $this->postJson('/api/v1/appointments/'.$appointmentId.'/cancel', ['reason' => 'Travel plans changed'])
            ->assertOk();

        $this->artisan('outbox:dispatch')->assertSuccessful();

        $notificationId = (string) DB::table('notifications')->where('user_id', $context['patient_user'])->value('id');

        $this->authenticate($context['supervisor']);

        // A notification id from someone else's inbox is simply not there.
        $this->postJson('/api/v1/me/notifications/'.$notificationId.'/read')
            ->assertNotFound()
            ->assertJsonPath('reason', 'notification_not_found');

        $this->assertNull(DB::table('notifications')->where('id', $notificationId)->value('read_at'));

        $this->authenticate($context['patient_user']);

        $this->postJson('/api/v1/me/notifications/'.$notificationId.'/read')
            ->assertOk()
            ->assertJsonPath('changed', true);

        $this->assertNotNull(DB::table('notifications')->where('id', $notificationId)->value('read_at'));

        $unread = DB::table('notifications')->where('user_id', $context['patient_user'])->whereNull('read_at')->count();
        $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('marked', $unread);
        $this->getJson('/api/v1/me/notifications')->assertJsonPath('meta.unread', 0);
    }

    public function test_a_recorded_payment_notifies_the_patient(): void
    {
        $context = $this->context();
        $this->authenticate($context['patient_user']);

        $appointmentId = (string) $this->postJson('/api/v1/appointments', [
            'slot_id' => $context['slot'],
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'notify-5'])->json('appointment_id');

        $obligationId = (string) DB::table('payment_obligations')->where('appointment_id', $appointmentId)->value('id');

        // The desk takes a cash payment at the clinic.
        (new ObligationService)->record($context['provider'], $obligationId, 'payment', 25000, 'cash', $context['supervisor'], 'notify-cash-1', 'paid at the desk');

        $this->artisan('outbox:dispatch')->assertSuccessful();

        $types = array_column($this->getJson('/api/v1/me/notifications')->json('data'), 'event_type');

        $this->assertContains('payment.recorded', $types);
    }

    public function test_a_sweep_status_maps_to_no_event(): void
    {
        // A sweep that expires a hold is not news to a person.
        $this->assertNull(Outbox::eventForTransition('awaiting_payment', 'expired'));
        // A creation is the one exception: the confirmation hangs off the booking's event.
        $this->assertSame(Outbox::BOOKED, Outbox::eventForTransition(null, 'confirmed'));
        $this->assertSame(Outbox::APPROVED, Outbox::eventForTransition('pending_approval', 'confirmed'));
        $this->assertSame(Outbox::CANCELLED, Outbox::eventForTransition('confirmed', 'cancelled_by_patient'));
    }

    public function test_the_dispatcher_is_registered_with_the_scheduler(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('outbox:dispatch')
            ->assertSuccessful();
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, slot: string, patient: string, patient_user: string, supervisor: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-07-01 09:00:00'),
            'patient' => $patient,
            'patient_user' => $patientUser,
            'supervisor' => $supervisor,
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('notification-api-test')->plainTextToken);
    }
}
