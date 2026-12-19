<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The patient's own cancellation: outside the six-hour window it cancels through the
 * state machine, inside it the clinic is told instead, and another patient's visit is
 * never theirs to cancel.
 */
final class PatientCancellationApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_visit_beyond_the_window_is_cancelled(): void
    {
        [$user, $appointment] = $this->visit(20);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertOk()
            ->assertJsonPath('status', 'cancelled');

        $this->assertSame('cancelled_by_patient', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_a_visit_inside_six_hours_is_refused(): void
    {
        [$user, $appointment] = $this->visit(3);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'cancellation_window_closed');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_another_patients_visit_is_not_found(): void
    {
        [, $appointment] = $this->visit(20);
        $stranger = User::query()->findOrFail($this->makeUser());

        $this->actingAs($stranger, 'sanctum')
            ->postJson('/api/v1/me/appointments/'.$appointment.'/cancel')
            ->assertStatus(404);
    }

    /** @return array{0: User, 1: string} */
    private function visit(int $hoursAhead): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $userId = $this->makeUser();
        $patient = $this->makePatient($userId);
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $starts = CarbonImmutable::now('UTC')->addHours($hoursAhead);

        $appointment = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $starts->format('Y-m-d H:i:s'),
            $starts->addMinutes(30)->format('Y-m-d H:i:s'),
        );

        return [User::query()->findOrFail($userId), $appointment];
    }
}
