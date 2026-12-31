<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use App\Models\User;
use App\Payments\ObligationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One tap, one answer.
 *
 * «حاضر» is arrived, started and finished, and the desk should not have to send three
 * requests for one fact: a failure between them would leave a visit arrived and never
 * closed, which is the state the strip exists to clear. The authority is the same as the
 * single transitions it stands for, not wider.
 */
final class VisitOutcomeApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_visits_doctor_records_the_visit_as_attended_in_one_request(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        // The door arrives the patient first: arriving is the desk's, and the doctor's
        // «حاضر» starts and finishes a visit that is already in the waiting room.
        $this->actingAsMember($context);
        $this->postJson($this->base($context, $appointment).'/check-in')->assertOk();

        // G-06 is collection first: a visit does not start until the desk has recorded
        // the money, and «حاضر» walks the visit through start as well.
        (new ObligationService)->record(
            $context['provider'],
            (string) DB::table('payment_obligations')->where('appointment_id', $appointment)->value('id'),
            ObligationService::PAYMENT,
            25000,
            'cash',
            $context['member'],
            'cash-'.$appointment,
        );

        $this->actingAsDoctor($context);

        $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'attended'])
            ->assertOk()
            ->assertJsonPath('status', 'completed');

        // The history rows carry the same instant when one request writes them, so the
        // order is not the assertion: what happened is.
        $steps = DB::table('appointment_status_history')
            ->where('appointment_id', $appointment)
            ->pluck('to_status')
            ->all();

        sort($steps);

        // confirmed is the booking, checked_in is the desk, and the doctor's one request
        // wrote the two that move the visit.
        $this->assertSame(['checked_in', 'completed', 'confirmed', 'in_progress'], $steps);
    }

    public function test_the_visits_doctor_cannot_arrive_a_visit_that_has_not_been_arrived(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsDoctor($context);

        $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'attended'])
            ->assertStatus(409)
            ->assertJsonPath('reason', 'check_in_at_the_desk');

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appointment)->value('status'));
    }

    public function test_the_desk_records_a_no_show_in_one_request(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        // A no-show is recorded once the visit's own time has come: before that the
        // answer is that the visit has not happened yet.
        DB::table('appointments')->where('id', $appointment)->update([
            'starts_at' => now()->subHour()->toDateTimeString(),
            'ends_at' => now()->subMinutes(30)->toDateTimeString(),
        ]);

        $this->actingAsMember($context);

        $answer = $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'no_show']);

        // The body is the message: a conflict here names the reason it refused.
        $this->assertSame(200, $answer->status(), (string) $answer->getContent());
        $answer->assertJsonPath('status', 'no_show');
    }

    public function test_the_desk_cannot_say_the_patient_came(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        // The desk holds operations and is not the visit's doctor: arriving a patient is
        // one thing, saying the visit happened is the doctor's own act.
        $this->actingAsMember($context);

        $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'attended'])
            ->assertForbidden();
    }

    public function test_a_visit_that_is_no_longer_open_is_not_closed_again(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsMember($context);
        // Letting a visit go is not a provider-scoped route: the desk and the patient use
        // the same door, and the controller decides who may open it.
        $this->postJson('/api/v1/appointments/'.$appointment.'/cancel', ['reason' => 'اختبار'])->assertOk();

        $this->actingAsDoctor($context);
        $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'attended'])
            ->assertStatus(409);
    }

    public function test_an_unknown_outcome_is_refused(): void
    {
        $context = $this->context();
        $appointment = $this->book($context);

        $this->actingAsDoctor($context);

        $this->postJson($this->base($context, $appointment).'/outcome', ['outcome' => 'maybe'])
            ->assertStatus(422);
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

    /** @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string, member: string} */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();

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
            'patient' => $this->makePatient(),
            'member' => $this->makeUser(),
        ];
    }

    /** @param  array<string, string>  $context */
    private function actingAsDoctor(array $context): void
    {
        $userId = (string) DB::table('doctor_profiles')->where('id', $context['doctor'])->value('user_id');

        if (! DB::table('provider_memberships')->where('provider_id', $context['provider'])->where('user_id', $userId)->exists()) {
            $this->makeMembership($context['provider'], $userId);
        }

        $this->authenticate($userId);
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
        $this->withToken((string) $user->createToken('visit-outcome-test')->plainTextToken);
    }
}
