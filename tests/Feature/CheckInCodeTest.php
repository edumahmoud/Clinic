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
 * The QR pass that checks a visit in.
 *
 * What is checked: the pass is issued only for a confirmed appointment, only by someone
 * who works there; it is stored as a hash; redeeming it moves the appointment through the
 * existing transition and records it against the patient; it works exactly once; it stops
 * working when it expires; and issuing a new pass closes the old one.
 */
final class CheckInCodeTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_staff_issue_a_pass_for_a_confirmed_appointment(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);

        $response = $this->postJson($this->issueUrl($context))->assertCreated();

        $code = (string) $response->json('code');

        $this->assertSame(48, strlen($code));
        $this->assertStringEndsWith($code, (string) $response->json('check_in_url'));

        // Only the hash is kept: the code cannot be read back out of the database.
        $this->assertSame(0, DB::table('appointment_checkin_codes')->where('code_hash', $code)->count());
        $this->assertSame(1, DB::table('appointment_checkin_codes')->where('code_hash', hash('sha256', $code))->count());
    }

    public function test_redeeming_the_pass_checks_the_appointment_in_once(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);
        $code = (string) $this->postJson($this->issueUrl($context))->assertCreated()->json('code');

        $this->postJson('/api/v1/check-in/'.$code)
            ->assertOk()
            ->assertJsonPath('status', 'checked_in');

        $this->assertSame('checked_in', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
        $this->assertSame(
            1,
            DB::table('appointment_status_history')
                ->where('appointment_id', $context['appointment'])
                ->where('reason', 'self_check_in')
                ->count()
        );

        // The same pass a second time is spent, not a second check-in.
        $this->postJson('/api/v1/check-in/'.$code)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'code_already_used');
    }

    public function test_an_expired_pass_is_refused(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);
        $code = (string) $this->postJson($this->issueUrl($context))->assertCreated()->json('code');

        DB::table('appointment_checkin_codes')
            ->where('code_hash', hash('sha256', $code))
            ->update(['expires_at' => now()->subMinute()]);

        $this->postJson('/api/v1/check-in/'.$code)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'code_expired');

        $this->assertSame('confirmed', (string) DB::table('appointments')->where('id', $context['appointment'])->value('status'));
    }

    public function test_a_code_that_was_never_issued_is_not_found(): void
    {
        $this->postJson('/api/v1/check-in/'.str_repeat('a', 48))
            ->assertNotFound()
            ->assertJsonPath('reason', 'code_not_found');
    }

    public function test_issuing_a_second_pass_closes_the_first(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);

        $first = (string) $this->postJson($this->issueUrl($context))->assertCreated()->json('code');
        $this->postJson($this->issueUrl($context))->assertCreated();

        $this->postJson('/api/v1/check-in/'.$first)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'code_expired');
    }

    public function test_a_pass_is_only_issued_for_a_confirmed_appointment(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);

        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'cancelled_by_patient']);

        $this->postJson($this->issueUrl($context))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'appointment_not_confirmed');
    }

    public function test_a_member_of_another_provider_cannot_issue_a_pass(): void
    {
        $context = $this->context();
        $other = $this->context();
        $this->actingAsStaff($other);

        $this->postJson($this->issueUrl($context))->assertForbidden();
    }

    public function test_a_patient_without_an_account_cannot_check_in(): void
    {
        $context = $this->context();
        $this->actingAsStaff($context);
        $code = (string) $this->postJson($this->issueUrl($context))->assertCreated()->json('code');

        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => null]);

        $this->postJson('/api/v1/check-in/'.$code)
            ->assertStatus(409)
            ->assertJsonPath('reason', 'patient_has_no_account');

        // The pass was not spent by the refusal.
        $this->assertNull(
            DB::table('appointment_checkin_codes')->where('code_hash', hash('sha256', $code))->value('used_at')
        );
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
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-10-01 09:00:00');
        $patient = $this->makePatient();
        $staff = $this->makeUser();

        // The patient's own account: self check-in is recorded against them.
        $patientUser = $this->makeUser();
        DB::table('patients')->where('id', $patient)->update(['user_id' => $patientUser]);

        $booking = (app(BookingService::class))->book($provider, $slot, $patient, $staff, (string) Str::uuid(), 'web', AppointmentHistory::PROVIDER);

        return [
            'provider' => $provider,
            'appointment' => (string) $booking->appointmentId,
            'patient' => $patient,
            'staff' => $staff,
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsStaff(array $context): void
    {
        $membershipId = $this->makeMembership($context['provider'], $context['staff']);
        $this->makeCapabilityGrant($context['provider'], $membershipId, 'operations');

        $user = User::query()->findOrFail($context['staff']);

        $this->withToken((string) $user->createToken('check-in-test')->plainTextToken);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function issueUrl(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/check-in-code';
    }
}
