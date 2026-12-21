<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Channels\NotificationMail;
use App\Notifications\Outbox;
use App\Notifications\OutboxDispatcher;
use App\Notifications\Sms\SmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Email and SMS behind the outbox.
 *
 * The rules under test: in-app is written whatever the channel configuration says, a
 * switched-off channel produces no delivery row at all, a switched-on channel sends to the
 * recipient and is recorded as sent, and a channel that fails leaves the in-app
 * notification in place and records why.
 */
final class NotificationChannelTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_in_app_is_written_even_when_every_other_channel_is_off(): void
    {
        config(['notifications.channels.email' => false, 'notifications.channels.sms' => false]);
        Mail::fake();

        $user = $this->makeUser();
        $this->recordEvent([$user]);

        // The outbox drains the event as it commits, so the person already has their
        // in-app row and a second pass has nothing left to deliver. What this holds is
        // that the row exists and that no channel was used to produce it.
        $counts = app(OutboxDispatcher::class)->dispatch();

        $this->assertSame(1, DB::table('notifications')->where('user_id', $user)->count());
        $this->assertSame(0, $counts['delivered']);
        $this->assertSame(0, DB::table('notification_deliveries')->count());
        Mail::assertNothingSent();
    }

    public function test_email_is_sent_and_recorded_when_switched_on(): void
    {
        config(['notifications.channels.email' => true, 'notifications.channels.sms' => false]);
        Mail::fake();

        $user = $this->makeUser();
        $this->recordEvent([$user]);

        app(OutboxDispatcher::class)->dispatch();

        Mail::assertSent(NotificationMail::class, 1);

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();
        $this->assertNotNull($delivery);
        $this->assertSame('email', $delivery->channel);
        $this->assertSame('sent', $delivery->status);
    }

    public function test_sms_goes_through_the_configured_gateway(): void
    {
        config(['notifications.channels.email' => false, 'notifications.channels.sms' => true]);

        $gateway = new class implements SmsGateway
        {
            /** @var array<int, array{phone: string, message: string}> */
            public array $sent = [];

            public function send(string $phone, string $message): void
            {
                $this->sent[] = ['phone' => $phone, 'message' => $message];
            }
        };
        $this->app->instance(SmsGateway::class, $gateway);

        $user = $this->makeUser();
        DB::table('users')->where('id', $user)->update(['phone' => '+201000000009']);
        $this->recordEvent([$user]);

        app(OutboxDispatcher::class)->dispatch();

        $this->assertCount(1, $gateway->sent);
        $this->assertSame('+201000000009', $gateway->sent[0]['phone']);
        $this->assertSame('sent', DB::table('notification_deliveries')->where('user_id', $user)->value('status'));
    }

    public function test_a_recipient_without_a_phone_is_recorded_as_failed_not_lost(): void
    {
        config(['notifications.channels.email' => false, 'notifications.channels.sms' => true]);
        $this->app->instance(SmsGateway::class, new class implements SmsGateway
        {
            public function send(string $phone, string $message): void {}
        });

        $user = $this->makeUser();
        DB::table('users')->where('id', $user)->update(['phone' => null]);
        $this->recordEvent([$user]);

        app(OutboxDispatcher::class)->dispatch();

        // The in-app row is still there: a channel never takes it down with it.
        $this->assertSame(1, DB::table('notifications')->where('user_id', $user)->count());

        $delivery = DB::table('notification_deliveries')->where('user_id', $user)->first();
        $this->assertSame('failed', $delivery->status);
        $this->assertSame('recipient_has_no_phone', $delivery->last_error);
    }

    /**
     * @param  array<int, string>  $recipients
     */
    private function recordEvent(array $recipients): void
    {
        Outbox::record(
            Outbox::CANCELLED,
            'appointment',
            (string) Str::uuid(),
            ['appointment_id' => (string) Str::uuid()],
            $recipients,
            null,
        );
    }
}
