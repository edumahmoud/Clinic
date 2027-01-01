<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Notifications\Outbox;
use App\Notifications\OutboxDispatcher;
use App\Notifications\Push\PushSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Push behind the outbox.
 *
 * The rules under test: a switched-off channel queues nothing, an account with no
 * phone registered is skipped rather than failed, a patient who turned this kind of
 * event off is not sent it, and a registered phone gets the words and the ids the app
 * opens the visit with.
 */
final class PushChannelTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_switched_off_channel_queues_nothing(): void
    {
        config(['notifications.channels.push' => false]);

        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');
        $this->recordEvent($user);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertSame(0, DB::table('notification_deliveries')->count());
    }

    public function test_a_phone_that_is_not_registered_is_skipped_not_failed(): void
    {
        config(['notifications.channels.push' => true]);

        $user = $this->makeUser();
        $this->recordEvent($user);

        app(OutboxDispatcher::class)->dispatch();

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();

        $this->assertNotNull($delivery);
        $this->assertSame('push', (string) $delivery->channel);
        $this->assertSame('skipped', (string) $delivery->status);
        $this->assertSame('no_device_tokens', (string) $delivery->last_error);
    }

    public function test_one_dead_phone_does_not_mark_the_message_lost(): void
    {
        config(['notifications.channels.push' => true]);

        $user = $this->makeUser();
        $this->registerToken($user, 'token-dead');
        $this->registerToken($user, 'token-live');

        $this->app->instance(PushSender::class, new class implements PushSender
        {
            public function send(string $token, string $title, string $body, array $data = []): void
            {
                if ($token === 'token-dead') {
                    throw new \RuntimeException('fcm_404');
                }
            }
        });

        $this->recordEvent($user);
        app(OutboxDispatcher::class)->dispatch();

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();

        $this->assertNotNull($delivery);
        $this->assertSame('sent', (string) $delivery->status, 'the phone in their hand got it');
        $this->assertNull(DB::table('device_tokens')->where('token', 'token-dead')->first(), 'a token Firebase does not know is dropped');
        $this->assertNotNull(DB::table('device_tokens')->where('token', 'token-live')->first());
    }

    public function test_a_registered_phone_gets_the_words_and_the_visit(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');
        $this->recordEvent($user, [
            'appointment_id' => 'appt-1',
            'doctor_name' => 'د. هالة منصور',
            'starts_at' => '2027-03-10T10:30:00+02:00',
        ]);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(1, $sender->sent);
        $sent = $sender->sent[0];

        $this->assertSame('token-1', $sent['token']);
        $this->assertSame('تم استلام حجزك', $sent['title']);
        $this->assertStringContainsString('سيتم تأكيد الحجز بعد مكالمة الكول سنتر', $sent['body']);
        $this->assertStringContainsString('د. هالة منصور', $sent['body']);
        $this->assertSame('appt-1', $sent['data']['appointment_id']);
        $this->assertSame('appointment.booked', $sent['data']['event_type']);

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();
        $this->assertSame('sent', (string) $delivery->status);
    }

    public function test_a_booking_the_call_centre_took_leaves_as_the_confirmation_it_is(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');
        $this->recordEvent($user, [
            'appointment_id' => 'appt-1',
            'doctor_name' => 'هالة منصور',
            'starts_at' => '2027-03-10T10:30:00+02:00',
            'booking_reference' => 'T-0005',
            'booking_channel' => 'call_center',
        ]);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(1, $sender->sent);
        $sent = $sender->sent[0];

        // The operator had the patient on the line, so the call has already happened:
        // the booking leaves as the confirmation it is, with the doctor, the day, the
        // time and the reference, and no promise of a call still to come.
        $this->assertSame('تم تأكيد حجزك', $sent['title']);
        $this->assertStringNotContainsString('سيتم تأكيد الحجز', $sent['body']);
        $this->assertStringContainsString('د. هالة منصور', $sent['body']);
        $this->assertStringContainsString('T-0005', $sent['body']);
    }

    public function test_the_scheduled_sweep_closes_a_missed_visit_and_writes_the_in_app_row(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $userId = $this->makeUser();
        $this->registerToken($userId, 'token-1');

        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MASALLA');
        DB::table('branches')->where('id', $branch)->update(['name' => 'مركز المسلة']);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient($userId);

        // The visit is over and nobody recorded it: the command is the platform's own way
        // of closing it, so the test runs the command and not a row written by hand.
        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            CarbonImmutable::now('UTC')->subHours(3)->format('Y-m-d H:i:s'),
            CarbonImmutable::now('UTC')->subHours(2)->format('Y-m-d H:i:s'),
        );

        $this->artisan('appointments:close-unrecorded')
            ->expectsOutput('1 unrecorded visit(s) closed.')
            ->assertExitCode(0);

        $this->assertSame('no_show', (string) DB::table('appointments')->where('id', $appointment)->value('status'));

        $row = DB::table('notifications')->where('user_id', $userId)->first();
        $this->assertNotNull($row);
        $this->assertSame('appointment.no_show', (string) $row->event_type);
        $this->assertStringContainsString('مركز المسلة', (string) $row->payload);

        // A missed visit is on by default: the person is not in the app to see the row, so
        // the phone is the only place the message can land.
        $delivery = DB::table('notification_deliveries')->where('user_id', $userId)->where('channel', 'push')->first();
        $this->assertSame('sent', (string) $delivery->status);
        $this->assertNull($delivery->last_error);

        $this->assertCount(1, $sender->sent);
        $this->assertSame('فات موعدك', $sender->sent[0]['title']);
        $this->assertStringContainsString('مركز المسلة', $sender->sent[0]['body']);
    }

    public function test_a_missed_visit_keeps_the_phone_quiet_when_the_patient_turned_it_off(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $userId = $this->makeUser();
        $this->registerToken($userId, 'token-1');
        DB::table('user_notification_preferences')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'category' => 'visit_completed',
            'channel' => 'push',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MASALLA');
        DB::table('branches')->where('id', $branch)->update(['name' => 'مركز المسلة']);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient($userId);

        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            CarbonImmutable::now('UTC')->subHours(3)->format('Y-m-d H:i:s'),
            CarbonImmutable::now('UTC')->subHours(2)->format('Y-m-d H:i:s'),
        );

        $this->artisan('appointments:close-unrecorded')->assertExitCode(0);

        // The switch is the patient's: off means the record is written and the phone stays
        // quiet, which is the whole reason the category has a switch at all.
        $this->assertCount(0, $sender->sent);

        $delivery = DB::table('notification_deliveries')->where('user_id', $userId)->where('channel', 'push')->first();
        $this->assertSame('skipped', (string) $delivery->status);
        $this->assertSame('push_off', (string) $delivery->last_error);
        $this->assertNotNull(DB::table('notifications')->where('user_id', $userId)->first());
    }

    public function test_a_missed_visit_for_a_patient_with_no_account_tells_nobody(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MASALLA');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            CarbonImmutable::now('UTC')->subHours(3)->format('Y-m-d H:i:s'),
            CarbonImmutable::now('UTC')->subHours(2)->format('Y-m-d H:i:s'),
        );

        $this->artisan('appointments:close-unrecorded')->assertExitCode(0);

        // The type's own docblock says so: a message is addressed to an account, and a
        // patient without one gets nothing - not even a notice to the desk in their place.
        $this->assertCount(0, $sender->sent);
        $this->assertSame(0, DB::table('notifications')->count());
        $this->assertSame(0, DB::table('notification_deliveries')->count());
    }

    public function test_a_confirmation_names_the_branch_the_patient_is_going_to(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');
        $this->recordEvent($user, [
            'appointment_id' => 'appt-1',
            'doctor_name' => 'كريم عطية',
            'starts_at' => '2027-01-06T18:30:00+02:00',
            'booking_reference' => 'E-0001',
            'booking_channel' => 'call_center',
            'branch_name' => 'مركز المسلة',
        ]);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(1, $sender->sent);
        $body = $sender->sent[0]['body'];

        // Where the patient is going, between the doctor and the hour: a centre with two
        // branches sent people to the wrong door by naming the doctor and the time alone.
        $this->assertStringContainsString('مركز المسلة', $body);
        $this->assertMatchesRegularExpression('/د\. كريم عطية · مركز المسلة · /u', $body);
    }

    public function test_a_booking_the_patient_made_themselves_tells_nobody(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patient = $this->makePatient($this->makeUser());
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-04-01 09:00:00');

        // The patient books from the app: the message is written for their list, and the
        // push is the one channel that stays quiet - a buzz about your own tap is noise.
        Outbox::recordTransition($provider, $visit, null, 'confirmed', AppointmentHistory::PATIENT);
        $this->assertSame(1, DB::table('outbox_events')->where('event_type', 'appointment.booked')->count());

        /** @var array<string, mixed> $own */
        $own = json_decode((string) DB::table('outbox_events')->where('event_type', 'appointment.booked')->value('payload'), true);
        $this->assertArrayHasKey('push_excluded', $own);

        // The same booking made by the centre is the one the patient has to hear about:
        // nothing on their phone moved when the desk pressed the button, so its message
        // is not withheld from the push.
        Outbox::recordTransition($provider, $visit, null, 'confirmed', AppointmentHistory::PROVIDER);
        $this->assertSame(2, DB::table('outbox_events')->where('event_type', 'appointment.booked')->count());

        /** @var array<string, mixed> $desk */
        $desk = json_decode((string) DB::table('outbox_events')->where('event_type', 'appointment.booked')->orderByDesc('occurred_at')->value('payload'), true);
        $this->assertArrayNotHasKey('push_excluded', $desk);
    }

    public function test_a_move_the_centre_made_reaches_the_visit_it_moved_and_nobody_else(): void
    {
        config(['notifications.channels.push' => true]);

        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);
        // A delegate who holds `staff` and has nothing to do with this visit: he is not
        // the doctor whose diary moved and he does not hold the call.
        $staff = $this->makeUser();
        $membership = $this->makeMembership($provider, $staff);
        $this->makeCapabilityGrant($provider, $membership, 'staff');
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-04-01 09:00:00');

        Outbox::recordTransition($provider, $visit, 'confirmed', 'rescheduled', AppointmentHistory::PROVIDER);

        app(OutboxDispatcher::class)->dispatch();

        // The patient is told the visit moved, and so is the visit's own doctor: his
        // diary is the thing that changed. The console's inbox is a person's own work,
        // so a delegate who answers for nothing here is not told about it.
        $this->assertSame(1, DB::table('notifications')->where('user_id', $patientUser)->count());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $doctorUser)->count());
        $this->assertSame(
            'appointment.rescheduled',
            (string) DB::table('notifications')->where('user_id', $doctorUser)->value('event_type'),
        );
        $this->assertSame(0, DB::table('notifications')->where('user_id', $staff)->count());
    }

    public function test_what_the_patient_does_himself_is_in_his_list_and_not_on_his_phone(): void
    {
        config(['notifications.channels.push' => true]);

        $this->fakeSender();
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patientUser = $this->makeUser();
        $this->registerToken($patientUser, 'token-1');
        $patient = $this->makePatient($patientUser);
        $visit = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-04-01 09:00:00');

        // The two things a patient does himself: moves the visit, and calls it off.
        foreach (['rescheduled', 'cancelled_by_patient'] as $to) {
            DB::table('notification_deliveries')->delete();
            DB::table('notifications')->delete();
            DB::table('outbox_events')->delete();

            Outbox::recordTransition($provider, $visit, 'confirmed', $to, AppointmentHistory::PATIENT);

            app(OutboxDispatcher::class)->dispatch();

            $this->assertSame(1, DB::table('notifications')->where('user_id', $patientUser)->count(), $to);
            $this->assertSame(
                0,
                DB::table('notification_deliveries')
                    ->where('user_id', $patientUser)
                    ->where('channel', 'push')
                    ->count(),
                $to.' must not push the patient who did it',
            );
        }

        // The same two done by the centre are news: they reach the phone.
        foreach (['rescheduled', 'cancelled_by_provider'] as $to) {
            DB::table('notification_deliveries')->delete();
            DB::table('notifications')->delete();
            DB::table('outbox_events')->delete();

            Outbox::recordTransition($provider, $visit, 'confirmed', $to, AppointmentHistory::PROVIDER);

            app(OutboxDispatcher::class)->dispatch();

            $this->assertSame(
                'sent',
                (string) DB::table('notification_deliveries')
                    ->where('user_id', $patientUser)
                    ->where('channel', 'push')
                    ->value('status'),
                $to.' must reach the patient',
            );
        }
    }

    public function test_a_kind_of_event_the_patient_turned_off_is_not_pushed(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');

        DB::table('user_notification_preferences')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $user,
            'category' => 'new_booking',
            'channel' => 'push',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->recordEvent($user);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(0, $sender->sent);

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();
        $this->assertSame('skipped', (string) $delivery->status);
        $this->assertSame('push_off', (string) $delivery->last_error);
    }

    public function test_a_composed_offer_reaches_the_phone_with_the_persons_own_words(): void
    {
        config(['notifications.channels.push' => true]);

        $sender = $this->fakeSender();
        $user = $this->makeUser();
        $this->registerToken($user, 'token-1');

        // A composed message is not triggered by an event, so nothing in the event map
        // knows it: the type the composer used has to carry the words.
        $this->recordEvent($user, [
            'campaign_id' => 'campaign-1',
            'title' => 'رسالة تجريبية',
            'body_ar' => 'هذه رسالة تجريبية للتأكد من وصول إشعارات العيادة.',
        ], 'campaign.offer');

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(1, $sender->sent);
        $this->assertSame('رسالة تجريبية', $sender->sent[0]['title']);
        $this->assertStringContainsString('رسالة تجريبية', $sender->sent[0]['body']);

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();
        $this->assertSame('sent', (string) $delivery->status);
    }

    private function fakeSender(): object
    {
        $sender = new class implements PushSender
        {
            /** @var array<int, array{token: string, title: string, body: string, data: array<string, string>}> */
            public array $sent = [];

            public function send(string $token, string $title, string $body, array $data = []): void
            {
                $this->sent[] = ['token' => $token, 'title' => $title, 'body' => $body, 'data' => $data];
            }
        };

        $this->app->instance(PushSender::class, $sender);

        return $sender;
    }

    private function registerToken(string $userId, string $token): void
    {
        DB::table('device_tokens')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'token' => $token,
            'platform' => 'android',
            'last_seen_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function recordEvent(string $userId, array $payload = [], string $eventType = 'appointment.booked'): void
    {
        DB::table('outbox_events')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => null,
            'event_type' => $eventType,
            'aggregate_type' => 'appointment',
            'aggregate_id' => 'appt-1',
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'recipients' => json_encode([$userId], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'available_at' => now(),
            'attempts' => 0,
            'created_at' => now(),
        ]);
    }
}
