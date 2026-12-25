<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\Channels\ChannelSkipped;
use App\Notifications\Channels\SmsChannel;
use App\Notifications\Sms\LogSmsGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A composed message is the centre manager's to send, and reaches the patients it named.
 *
 * The audience is resolved from the centre's own visits, so what the sender sees before
 * pressing send is what the send does - and a patient who turned offers off is left out
 * of both the count and the send. Nobody else in the centre sends one, and a manager of
 * another centre cannot send to these patients at all.
 */
final class OfferCampaignTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_centres_manager_sends_an_offer_and_it_reaches_the_patients_it_named(): void
    {
        [$provider, $attended] = $this->centreWithAnAttendedPatient();

        $this->authenticate($this->memberWithRole($provider, 'provider_supervisor'));

        $preview = $this->postJson("/api/v1/providers/{$provider}/campaigns/preview", [
            'audience' => ['filter' => 'attended_12m'],
        ])->assertOk();

        $this->assertSame(1, $preview->json('recipients'));

        $sent = $this->postJson("/api/v1/providers/{$provider}/campaigns", [
            'title' => 'خصم على التنظيف',
            'body_ar' => 'خصم ٢٠٪ على تنظيف الأسنان هذا الشهر.',
            'audience' => ['filter' => 'attended_12m'],
        ])->assertCreated();

        $this->assertSame(1, $sent->json('recipients'));
        $this->assertSame(1, DB::table('notification_campaigns')->count());

        $event = DB::table('outbox_events')->where('event_type', 'campaign.offer')->first();
        $this->assertNotNull($event);
        $this->assertSame([$attended], json_decode((string) $event->recipients, true));
    }

    public function test_the_manager_of_another_centre_cannot_send_to_these_patients(): void
    {
        [$provider] = $this->centreWithAnAttendedPatient();

        // A manager in his own right, at a centre that is not this one.
        $elsewhere = $this->makeProvider();
        $this->authenticate($this->memberWithRole($elsewhere, 'provider_supervisor'));

        $this->postJson("/api/v1/providers/{$provider}/campaigns", [
            'title' => 'عرض',
            'body_ar' => 'نص',
        ])->assertForbidden();

        $this->assertSame(0, DB::table('notification_campaigns')->count());
    }

    public function test_the_operations_manager_cannot_send_an_offer(): void
    {
        [$provider] = $this->centreWithAnAttendedPatient();

        $desk = $this->memberWithRole($provider, 'booking_employee', ['operations']);
        $this->authenticate($desk);

        $this->postJson("/api/v1/providers/{$provider}/campaigns", [
            'title' => 'عرض',
            'body_ar' => 'نص',
        ])->assertForbidden();

        $this->assertSame(0, DB::table('notification_campaigns')->count());
    }

    public function test_the_call_centre_cannot_send_an_offer(): void
    {
        [$provider] = $this->centreWithAnAttendedPatient();

        $phone = $this->memberWithRole($provider, 'booking_employee', ['booking']);
        $this->authenticate($phone);

        $this->postJson("/api/v1/providers/{$provider}/campaigns", [
            'title' => 'عرض',
            'body_ar' => 'نص',
        ])->assertForbidden();

        $this->assertSame(0, DB::table('notification_campaigns')->count());
    }

    public function test_a_patient_who_turned_offers_off_is_not_in_the_audience(): void
    {
        [$provider, $attended] = $this->centreWithAnAttendedPatient();

        DB::table('user_notification_preferences')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $attended,
            'category' => 'offers',
            'channel' => 'push',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($this->memberWithRole($provider, 'provider_supervisor'));

        $preview = $this->postJson("/api/v1/providers/{$provider}/campaigns/preview", [
            'audience' => ['filter' => 'attended_12m'],
        ])->assertOk();

        $this->assertSame(0, $preview->json('recipients'));
        $this->assertSame(1, $preview->json('excluded.offers_off'));
    }

    public function test_a_number_that_said_stop_is_never_texted(): void
    {
        $user = $this->makeUser();
        $phone = '+201000000001';

        DB::table('users')->where('id', $user)->update(['phone' => $phone]);

        DB::table('sms_opt_outs')->insert([
            'id' => (string) Str::uuid(),
            'phone' => $phone,
            'reason' => 'stop',
            'created_at' => now(),
        ]);

        $channel = new SmsChannel(new LogSmsGateway);

        $this->expectException(ChannelSkipped::class);
        $channel->send($user, 'campaign.offer', []);
    }

    public function test_every_user_of_the_centre_is_one_choice_and_the_count_is_what_arrives(): void
    {
        // Someone who came here two years ago: outside every window, and still one of the
        // centre's users, because the app is what «كل المستخدمين» means.
        // The centre already has its branch, doctor and offering; a second branch would
        // collide on its own code, and the audience does not care which one it is.
        [$provider, $attended, $branch, $offering, $doctor] = $this->centreWithAnAttendedPatient();

        $longAgo = $this->makeUser();
        $longAgoPatient = $this->makePatient($longAgo);
        $old = $this->makeAppointment($provider, $branch, $offering, $doctor, $longAgoPatient, null);
        DB::table('appointments')->where('id', $old)->update([
            'status' => 'completed',
            'starts_at' => now()->subYears(2),
        ]);

        // And someone who turned offers off: reached by the choice, left out of the count
        // and out of the send, the same way the narrower windows leave them out.
        $silent = $this->makeUser();
        $silentPatient = $this->makePatient($silent);
        $this->makeAppointment($provider, $branch, $offering, $doctor, $silentPatient, null);
        DB::table('user_notification_preferences')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $silent,
            'category' => 'offers',
            'channel' => 'in_app',
            'enabled' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($this->memberWithRole($provider, 'provider_supervisor'));

        // The twelve-month window still leaves the two-year patient out, so the new choice
        // is the only one that reaches them.
        $window = $this->postJson("/api/v1/providers/{$provider}/campaigns/preview", [
            'audience' => ['filter' => 'attended_12m'],
        ])->assertOk();
        $this->assertSame(1, $window->json('recipients'));

        $preview = $this->postJson("/api/v1/providers/{$provider}/campaigns/preview", [
            'audience' => ['filter' => 'all_patients'],
        ])->assertOk();

        $this->assertSame(2, $preview->json('recipients'));
        $this->assertSame(1, $preview->json('excluded.offers_off'));

        $sent = $this->postJson("/api/v1/providers/{$provider}/campaigns", [
            'title' => 'عرض',
            'body_ar' => 'نص',
            'audience' => ['filter' => 'all_patients'],
        ])->assertCreated();

        $this->assertSame(2, $sent->json('recipients'));

        $event = DB::table('outbox_events')->where('event_type', 'campaign.offer')->first();
        $reached = json_decode((string) $event->recipients, true);
        $this->assertCount(2, $reached);
        $this->assertContains($attended, $reached);
        $this->assertContains($longAgo, $reached);
        $this->assertNotContains($silent, $reached);
    }

    /**
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
     */
    private function centreWithAnAttendedPatient(): array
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
            'status' => 'completed',
            'starts_at' => now()->subDays(3),
        ]);

        // The parts as well as the people: a test that needs a second visit here reuses
        // this centre's own branch, doctor and offering rather than making a rival one.
        return [$provider, $patientUser, $branch, $offering, $doctor];
    }

    /**
     * @param  array<int, string>  $capabilities
     */
    private function memberWithRole(string $providerId, string $role, array $capabilities = []): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($capabilities as $capability) {
            $this->makeCapabilityGrant($providerId, $membershipId, $capability);
        }

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('offer-test')->plainTextToken);
    }
}
