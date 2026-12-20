<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A visit that was moved is one visit, not two.
 *
 * The patient's list is what they are going to attend, so the appointment they left
 * behind must not sit there beside its replacement. It is not deleted either: the
 * history keeps it, with the reason it is gone and the visit that took its place, and
 * the slot it held goes back to being bookable.
 */
final class RescheduleHistoryTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_moved_visit_leaves_the_upcoming_list_and_the_new_one_takes_its_place(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $moved = $this->reschedule($original, $context['free_slot']);

        $upcoming = $this->getJson('/api/v1/me/appointments')->assertOk();

        $upcoming->assertJsonCount(1, 'data');
        $upcoming->assertJsonPath('data.0.id', $moved);
        $this->assertNotContains($original, array_column($upcoming->json('data'), 'id'));
    }

    public function test_the_history_keeps_the_visit_it_left_behind_with_its_reason(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $moved = $this->reschedule($original, $context['free_slot']);

        // The old visit still carries its original time, which is still ahead. It is in
        // the history because it was moved, not because its hour passed - and the list
        // has to find it either way.
        $history = $this->getJson('/api/v1/me/appointments?scope=past')->assertOk();

        $history->assertJsonPath('data.0.id', $original);
        $history->assertJsonPath('data.0.status', 'rescheduled');
        $history->assertJsonPath('data.0.status_note', __('app.appointment_status.rescheduled'));
        $history->assertJsonPath('data.0.replaced_by_id', $moved);
    }

    public function test_the_picture_url_a_client_is_given_is_one_it_can_call(): void
    {
        config(['app.url' => 'https://clinic.example.test/api']);

        $userId = $this->makeUser();
        $patientId = $this->makePatient($userId);
        $this->authenticate($userId);

        $url = (string) $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('face.png', 120, 120),
        ], ['Accept' => 'application/json'])->assertOk()->json('photo_url');

        // One /api, https, and the patient's own id: the root already carries the
        // prefix, so the path must not repeat it.
        $this->assertStringStartsWith('https://clinic.example.test/api/v1/patients/'.$patientId.'/photo', $url);
        $this->assertStringNotContainsString('/api/api/', $url);
        $this->assertStringNotContainsString('http://', $url);
    }

    public function test_moving_a_visit_twice_still_leaves_one_appointment_to_attend(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $first = $this->book($context);
        $second = $this->reschedule($first, $context['free_slot']);
        $third = $this->reschedule($second, $context['last_slot']);

        $upcoming = $this->getJson('/api/v1/me/appointments')->assertOk();

        $upcoming->assertJsonCount(1, 'data');
        $upcoming->assertJsonPath('data.0.id', $third);

        $this->assertSame('rescheduled', (string) DB::table('appointments')->where('id', $first)->value('status'));
        $this->assertSame('rescheduled', (string) DB::table('appointments')->where('id', $second)->value('status'));
    }

    public function test_the_slot_of_a_moved_visit_can_be_booked_by_someone_else(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $this->reschedule($original, $context['free_slot']);

        // The reservation the old visit held is released, so the slot is free again.
        $state = DB::table('appointment_reservations')->where('slot_id', $context['slot'])->value('state');

        $this->assertNotSame('active_hold', (string) $state);
        $this->assertNotSame('confirmed', (string) $state);

        $otherPatient = $this->makePatient();

        $again = (app(BookingService::class))->book(
            $context['provider'],
            $context['slot'],
            $otherPatient,
            $this->makeUser(),
            'reschedule-releases-the-slot',
        );

        $this->assertSame('confirmed', $again->status);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('reschedule-history-test-2')->plainTextToken);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function book(array $context): string
    {
        $response = $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'reschedule-history-'.uniqid()],
        )->assertCreated();

        return (string) $response->json('appointment_id');
    }

    /**
     * @param  array<string, string>  $context
     */
    private function reschedule(string $appointmentId, string $slotId): string
    {
        $response = $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $slotId]);

        $response->assertCreated();

        return (string) $response->json('appointment_id');
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00'),
            'free_slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 11:00:00'),
            'last_slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 13:00:00'),
            'patient' => $this->makePatient(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('reschedule-history-test')->plainTextToken);
    }
}
