<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The queue card: where this visit stands among the people already in the building.
 *
 * The queue is the room, not the diary. A patient who has not checked in holds no place,
 * two patients at two different doctors are two queues, and a visit with no doctor yet has
 * no queue to be in. The wait is the sum of the visits ahead, and it is only a number when
 * every one of those visits has a duration.
 */
final class PatientQueueApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_third_arrival_reads_third_place_and_an_hour(): void
    {
        $context = $this->context();

        $first = $this->book($context, $context['slots'][0], $this->makePatient());
        $second = $this->book($context, $context['slots'][1], $this->makePatient());
        $mine = $this->book($context, $context['slots'][2], $context['reader_patient']);

        $this->actingAsMember($context);
        foreach ([$first, $second, $mine] as $id) {
            $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$id.'/check-in')
                ->assertOk()
                ->assertJsonPath('status', 'checked_in');
        }

        $this->authenticate($context['reader_user']);

        $response = $this->getJson('/api/v1/me/appointments/'.$mine.'/queue');

        $response->assertOk();
        $response->assertJsonPath('state', 'waiting');
        $response->assertJsonPath('position', 3);
        $response->assertJsonPath('waiting_ahead', 2);
        // Two visits of thirty minutes ahead of this one.
        $response->assertJsonPath('estimated_minutes', 60);
        $response->assertJsonPath('estimate_basis', 'known');
    }

    public function test_a_patient_who_has_not_arrived_holds_no_place(): void
    {
        $context = $this->context();
        $mine = $this->book($context, $context['slots'][0], $context['reader_patient']);

        $this->authenticate($context['reader_user']);

        $this->getJson('/api/v1/me/appointments/'.$mine.'/queue')
            ->assertOk()
            ->assertJsonPath('state', 'not_waiting')
            ->assertJsonPath('position', null)
            ->assertJsonPath('estimated_minutes', null);
    }

    public function test_another_doctors_patients_are_not_in_this_queue(): void
    {
        $context = $this->context();

        $otherDoctor = $this->makeDoctorProfile();
        $otherOffering = $this->makeOffering($context['provider'], $context['branch'], $otherDoctor, $context['service']);
        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $otherOffering, 1, '2027-09-01 09:30:00');

        $elsewhere = $this->book($context, $otherSlot, $this->makePatient());
        $mine = $this->book($context, $context['slots'][0], $context['reader_patient']);

        $this->actingAsMember($context);
        foreach ([$elsewhere, $mine] as $id) {
            $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$id.'/check-in')->assertOk();
        }

        $this->authenticate($context['reader_user']);

        $this->getJson('/api/v1/me/appointments/'.$mine.'/queue')
            ->assertOk()
            ->assertJsonPath('position', 1)
            ->assertJsonPath('waiting_ahead', 0)
            ->assertJsonPath('estimated_minutes', 0);
    }

    public function test_another_patients_queue_is_not_found(): void
    {
        $context = $this->context();
        $theirs = $this->book($context, $context['slots'][0], $this->makePatient());

        $this->authenticate($context['reader_user']);

        $this->getJson('/api/v1/me/appointments/'.$theirs.'/queue')->assertNotFound();
    }

    /**
     * @return array<string, mixed>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $readerUser = $this->makeUser();

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'offering' => $offering,
            'slots' => [
                $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 09:00:00'),
                $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 10:00:00'),
                $this->makeSlot($provider, $branch, $offering, 1, '2027-09-01 11:00:00'),
            ],
            'member' => $this->makeUser(),
            'reader_user' => $readerUser,
            'reader_patient' => $this->makePatient($readerUser),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function book(array $context, string $slotId, string $patientId): string
    {
        $result = app(BookingService::class)->book(
            $context['provider'],
            $slotId,
            $patientId,
            $context['member'],
            (string) Str::uuid(),
            'web',
            AppointmentHistory::PROVIDER,
        );

        $this->assertTrue($result->isSuccess(), (string) $result->reason);

        return (string) $result->appointmentId;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function actingAsMember(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');
        $this->authenticate($context['member']);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('queue-test')->plainTextToken);
    }
}
