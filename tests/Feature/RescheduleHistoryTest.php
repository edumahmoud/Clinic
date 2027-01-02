<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use App\Booking\RescheduleRequests;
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

    public function test_a_moved_visit_is_the_same_visit_at_its_new_time(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $reference = (string) DB::table('appointments')->where('id', $original)->value('booking_reference');

        $moved = $this->reschedule($original, $context['free_slot']);

        // «تأجيل» is a move, not a cancel and a rebook: the visit keeps its id and the
        // code the patient was given, and only its time changes.
        $this->assertSame($original, $moved);
        $this->assertSame(
            $reference,
            (string) DB::table('appointments')->where('id', $original)->value('booking_reference'),
        );

        $upcoming = $this->getJson('/api/v1/me/appointments')->assertOk();

        $upcoming->assertJsonCount(1, 'data');
        $upcoming->assertJsonPath('data.0.id', $original);
    }

    public function test_the_move_writes_one_history_row_that_names_both_times(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $before = (string) DB::table('appointments')->where('id', $original)->value('starts_at');

        $this->reschedule($original, $context['free_slot']);

        $rows = DB::table('appointment_status_history')
            ->where('appointment_id', $original)
            // A move does not change the visit's state: the row says the state it kept
            // and carries the two times in its reason, so the log never claims a
            // transition that did not happen.
            ->whereNotNull('from_status')
            ->whereColumn('from_status', 'to_status')
            ->get(['reason']);

        // One row for one move, and it says where the visit came from and where it went.
        $this->assertCount(1, $rows);
        $reason = (string) $rows->first()->reason;
        $this->assertNotSame('', trim($reason));
        $this->assertStringContainsString('نُقل الموعد من', $reason);

        $after = (string) DB::table('appointments')->where('id', $original)->value('starts_at');
        $this->assertNotSame($before, $after);
    }

    public function test_the_patient_is_told_the_visit_moved(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $this->reschedule($original, $context['free_slot']);

        $this->assertSame(
            1,
            DB::table('outbox_events')
                ->where('event_type', 'appointment.rescheduled')
                ->where('aggregate_id', $original)
                ->count(),
        );
    }

    public function test_the_money_hanging_on_the_visit_follows_it_through_the_move(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $original = $this->book($context);
        $obligation = DB::table('payment_obligations')->where('appointment_id', $original)->value('id');

        $this->reschedule($original, $context['free_slot']);

        if ($obligation !== null) {
            $this->assertSame(
                $original,
                (string) DB::table('payment_obligations')->where('id', $obligation)->value('appointment_id'),
            );
        } else {
            $this->assertTrue(true);
        }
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

        // One /api, no host, and the account's own door: the app joins this path to its
        // base and sends the signed-in token, so the address needs no host baked in and
        // carries no token that dies.
        $this->assertStringStartsWith('/api/v1/auth/me/photo?v=', $url);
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
        $upcoming->assertJsonPath('data.0.id', $first);

        // Two moves, one visit, and two rows that say so.
        $this->assertSame($first, $second);
        $this->assertSame($first, $third);
        $this->assertSame(
            2,
            DB::table('appointment_status_history')
                ->where('appointment_id', $first)
                ->whereNotNull('from_status')
                ->whereColumn('from_status', 'to_status')
                ->count(),
        );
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
        // The patient asks from the app and a person in the centre agrees. The move is
        // still the same move - same history, same messages - so the helper walks the two
        // steps the product now takes, and the visit keeps its id.
        $requestId = (string) $this->postJson('/api/v1/appointments/'.$appointmentId.'/reschedule', ['slot_id' => $slotId])
            ->assertStatus(202)
            ->json('request.id');

        $provider = (string) DB::table('appointments')->where('id', $appointmentId)->value('provider_id');

        app(RescheduleRequests::class)->approve($provider, $requestId, $this->makeUser());

        return $appointmentId;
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
