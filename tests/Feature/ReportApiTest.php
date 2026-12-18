<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The provider's numbers.
 *
 * The assertions are on the figures themselves — counts, rates and money — not on
 * the shape of the response, because a report that answers 200 with the wrong total
 * is worse than one that fails.
 */
final class ReportApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_appointment_report_counts_every_appointment_by_status_and_day(): void
    {
        $context = $this->context();
        $this->authenticate($context['supervisor']);

        $response = $this->getJson($this->path($context, 'appointments').'?from=2027-03-01&to=2027-03-31');

        $response->assertOk();
        $response->assertJsonPath('totals.appointments', 4);
        $response->assertJsonPath('totals.by_status.completed', 2);
        $response->assertJsonPath('totals.by_status.no_show', 1);
        $response->assertJsonPath('totals.by_status.cancelled_by_patient', 1);
        $response->assertJsonPath('by_day.2027-03-01', 2);
        $response->assertJsonPath('by_day.2027-03-02', 2);
        $response->assertJsonPath('range.day_basis', 'branch local day');
        $response->assertJsonPath('range.timezone', 'per branch');

        // The April appointment is outside the range, and the branch filter excludes
        // the other branch's appointment.
        $this->getJson($this->path($context, 'appointments').'?from=2027-03-01&to=2027-03-31&branch_id='.$context['branch_b'])
            ->assertOk()
            ->assertJsonPath('totals.appointments', 1)
            ->assertJsonPath('totals.by_status.completed', 1);
    }

    public function test_a_late_evening_appointment_belongs_to_its_local_day(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'CAI');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        // 23:30 and 00:30 in Cairo: the same UTC date, two different local days.
        $this->appointment($provider, $branch, $offering, $doctor, $patient, '2027-03-01 21:30:00', 'completed');
        $this->appointment($provider, $branch, $offering, $doctor, $patient, '2027-03-01 22:30:00', 'completed');

        $this->authenticate($this->supervisorFor($provider));

        $report = $this->getJson('/api/v1/providers/'.$provider.'/reports/appointments?from=2027-03-01&to=2027-03-02');

        $report->assertOk();
        $report->assertJsonPath('range.day_basis', 'branch local day');
        // Without a branch filter the report spans branches, so it names the basis
        // rather than one timezone.
        $report->assertJsonPath('range.timezone', 'per branch');
        $report->assertJsonPath('by_day.2027-03-01', 1);
        $report->assertJsonPath('by_day.2027-03-02', 1);

        $this->getJson('/api/v1/providers/'.$provider.'/reports/appointments?from=2027-03-01&to=2027-03-02&branch_id='.$branch)
            ->assertOk()
            ->assertJsonPath('range.timezone', 'Africa/Cairo');

        // Asking for the second local day alone returns only the after-midnight visit.
        $this->getJson('/api/v1/providers/'.$provider.'/reports/appointments?from=2027-03-02&to=2027-03-02')
            ->assertOk()
            ->assertJsonPath('totals.appointments', 1);
    }

    public function test_the_revenue_report_comes_from_the_ledger(): void
    {
        $context = $this->context();
        $this->authenticate($context['supervisor']);

        $response = $this->getJson($this->path($context, 'revenue').'?from=2027-03-01&to=2027-03-31');

        $response->assertOk();
        $response->assertJsonCount(1, 'totals');
        $response->assertJsonPath('totals.0.currency', 'EGP');
        $response->assertJsonPath('totals.0.collected_minor', 35000);
        $response->assertJsonPath('totals.0.refunded_minor', 5000);
        $response->assertJsonPath('totals.0.net_minor', 30000);
        $response->assertJsonPath('totals.0.entries', 3);

        $branch = $this->getJson($this->path($context, 'revenue').'?from=2027-03-01&to=2027-03-31&branch_id='.$context['branch_a']);

        $branch->assertOk();
        $branch->assertJsonPath('totals.0.collected_minor', 25000);
        $branch->assertJsonPath('totals.0.refunded_minor', 5000);
        $branch->assertJsonPath('totals.0.net_minor', 20000);
    }

    public function test_the_rates_are_computed_from_the_counts(): void
    {
        $context = $this->context();
        $this->authenticate($context['supervisor']);

        $response = $this->getJson($this->path($context, 'rates').'?from=2027-03-01&to=2027-03-31');

        $response->assertOk();
        $response->assertJsonPath('counts.total', 4);
        $response->assertJsonPath('counts.completed', 2);
        $response->assertJsonPath('counts.no_show', 1);
        $response->assertJsonPath('counts.cancelled', 1);

        // One no-show out of three visits that were supposed to happen.
        $this->assertSame(0.3333, $response->json('no_show_rate'));
        // One cancellation out of four bookings.
        $this->assertSame(0.25, $response->json('cancellation_rate'));
    }

    public function test_a_member_needs_the_reports_capability_and_a_patient_is_refused(): void
    {
        $context = $this->context();
        $employee = $this->makeUser();
        $this->makeMembership($context['provider'], $employee);

        $this->authenticate($employee);

        $this->getJson($this->path($context, 'appointments').'?from=2027-03-01&to=2027-03-31')
            ->assertForbidden();

        // A patient is not a member at all.
        $this->authenticate($context['patient_user']);
        $this->getJson($this->path($context, 'appointments').'?from=2027-03-01&to=2027-03-31')
            ->assertForbidden();

        // The capability is what opens it.
        $membershipId = (string) DB::table('provider_memberships')
            ->where('provider_id', $context['provider'])
            ->where('user_id', $employee)
            ->value('id');

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membershipId,
            'capability' => 'reports',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($employee);

        $this->getJson($this->path($context, 'appointments').'?from=2027-03-01&to=2027-03-31')
            ->assertOk()
            ->assertJsonPath('totals.appointments', 4);
    }

    public function test_another_provider_and_a_foreign_branch_are_refused(): void
    {
        $context = $this->context();
        $otherProvider = $this->makeProvider();
        $otherSupervisor = $this->supervisorFor($otherProvider);

        $this->authenticate($otherSupervisor);

        $this->getJson($this->path($context, 'revenue').'?from=2027-03-01&to=2027-03-31')->assertForbidden();

        $this->authenticate($context['supervisor']);

        $this->getJson($this->path($context, 'revenue').'?from=2027-03-01&to=2027-03-31&branch_id='.$context['foreign_branch'])
            ->assertNotFound();
    }

    public function test_the_range_is_required_and_must_run_forwards(): void
    {
        $context = $this->context();
        $this->authenticate($context['supervisor']);

        $this->getJson($this->path($context, 'appointments'))->assertUnprocessable();

        $this->getJson($this->path($context, 'rates').'?from=2027-03-31&to=2027-03-01')
            ->assertUnprocessable();
    }

    /**
     * @return array{provider: string, branch_a: string, branch_b: string, foreign_branch: string, patient_user: string, supervisor: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branchA = $this->makeBranch($provider, 'A');
        $branchB = $this->makeBranch($provider, 'B');
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offeringA = $this->makeOffering($provider, $branchA, $doctor, $service);
        $offeringB = $this->makeOffering($provider, $branchB, $doctor, $service);

        $patientUser = $this->makeUser();
        $patient = $this->makePatient($patientUser);

        $completed = $this->appointment($provider, $branchA, $offeringA, $doctor, $patient, '2027-03-01 09:00:00', 'completed');
        $noShow = $this->appointment($provider, $branchA, $offeringA, $doctor, $patient, '2027-03-01 10:00:00', 'no_show');
        $this->appointment($provider, $branchA, $offeringA, $doctor, $patient, '2027-03-02 09:00:00', 'cancelled_by_patient');
        $otherBranch = $this->appointment($provider, $branchB, $offeringB, $doctor, $patient, '2027-03-02 11:00:00', 'completed');

        // Outside the March range on purpose.
        $this->appointment($provider, $branchA, $offeringA, $doctor, $patient, '2027-04-10 09:00:00', 'completed');

        $this->ledger($provider, $completed, 'payment', 25000, '2027-03-01 12:00:00');
        $this->ledger($provider, $completed, 'refund', 5000, '2027-03-05 12:00:00');
        $this->ledger($provider, $otherBranch, 'payment', 10000, '2027-03-02 12:00:00');

        $foreignProvider = $this->makeProvider();

        return [
            'provider' => $provider,
            'branch_a' => $branchA,
            'branch_b' => $branchB,
            'foreign_branch' => $this->makeBranch($foreignProvider, 'X'),
            'patient_user' => $patientUser,
            'supervisor' => $this->supervisorFor($provider),
        ];
    }

    private function appointment(string $provider, string $branch, string $offering, string $doctor, string $patient, string $startsAt, string $status): string
    {
        $id = $this->makeAppointment(
            $provider,
            $branch,
            $offering,
            $doctor,
            $patient,
            null,
            $startsAt,
            date('Y-m-d H:i:s', strtotime($startsAt) + 1800)
        );

        DB::table('appointments')->where('id', $id)->update(['status' => $status]);

        return $id;
    }

    private function ledger(string $provider, string $appointmentId, string $type, int $amountMinor, string $occurredAt): void
    {
        $obligationId = (string) DB::table('payment_obligations')
            ->where('provider_id', $provider)
            ->where('appointment_id', $appointmentId)
            ->value('id');

        if ($obligationId === '') {
            $obligationId = (string) Str::uuid();

            DB::table('payment_obligations')->insert([
                'id' => $obligationId,
                'provider_id' => $provider,
                'appointment_id' => $appointmentId,
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'collection_policy' => 'pay_at_clinic',
                'price_minor' => 25000,
                'state' => $type === 'refund' ? 'refunded' : 'paid',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('payment_transactions')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'obligation_id' => $obligationId,
            'type' => $type,
            'amount_minor' => $amountMinor,
            'currency' => 'EGP',
            'method' => 'cash',
            'occurred_at' => $occurredAt,
            'created_at' => now(),
        ]);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    /**
     * @param  array{provider: string}  $context
     */
    private function path(array $context, string $report): string
    {
        return '/api/v1/providers/'.$context['provider'].'/reports/'.$report;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('report-api-test')->plainTextToken);
    }
}
