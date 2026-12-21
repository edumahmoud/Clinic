<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\BroadcastComposer;
use App\Livewire\NotificationsScreen;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The inbox every role shares, and the manager's composer on top of it.
 */
final class NotificationsScreenTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private function inbox(string $userId, string $eventType, array $payload): string
    {
        $eventId = (string) Str::uuid();

        DB::table('outbox_events')->insert([
            'id' => $eventId,
            'provider_id' => null,
            'event_type' => $eventType,
            'aggregate_type' => 'appointment',
            'aggregate_id' => (string) Str::uuid(),
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'recipients' => json_encode([$userId], JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
            'available_at' => now(),
            'attempts' => 0,
            'created_at' => now(),
        ]);

        $id = (string) Str::uuid();

        DB::table('notifications')->insert([
            'id' => $id,
            'user_id' => $userId,
            'provider_id' => null,
            'outbox_event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);

        return $id;
    }

    public function test_a_patient_reads_their_own_inbox_and_marks_it_read(): void
    {
        $userId = $this->makeUser();
        $this->inbox($userId, 'appointment.reminder', [
            'booking_reference' => 'CF-ABC123',
            'branch_name' => 'مدينة نصر',
            'doctor_name' => 'د. سارة',
        ]);

        $this->actingAs(User::query()->findOrFail($userId));

        $this->get('/app/notifications')
            ->assertOk()
            ->assertSee('CF-ABC123')
            ->assertSee(__('app.notifications.types.appointment.reminder'));

        Livewire::test(NotificationsScreen::class)
            ->call('markAllRead')
            ->assertOk();

        $this->assertSame(0, DB::table('notifications')->where('user_id', $userId)->whereNull('read_at')->count());
    }

    public function test_only_a_supervisor_reaches_the_composer(): void
    {
        $provider = $this->makeProvider();
        $stranger = $this->makeUser();

        $this->actingAs(User::query()->findOrFail($stranger));
        $this->get('/app/notifications/compose')->assertForbidden();

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($supervisor));
        $this->get('/app/notifications/compose')->assertOk()->assertSee(__('app.notifications.compose_title'));
    }

    public function test_the_composer_previews_the_audience_before_sending(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $starts = CarbonImmutable::now('UTC')->addDays(3);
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

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($supervisor));

        Livewire::test(BroadcastComposer::class)
            ->set('title', 'إغلاق الجمعة')
            ->set('body', 'المركز مغلق يوم الجمعة القادم.')
            ->set('audience', 'patients')
            ->call('previewAudience')
            ->assertSet('preview', 1)
            ->call('send')
            ->assertSet('title', '');

        $this->assertSame(1, DB::table('notification_broadcasts')->count());
        $this->assertSame(1, DB::table('outbox_events')->where('event_type', 'message.broadcast')->count());
    }
}
