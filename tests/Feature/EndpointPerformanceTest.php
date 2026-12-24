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
 * How long the main endpoints take, and how many queries they need to get there.
 *
 * This is a measurement, not a benchmark: it seeds a clinic of a realistic size and times
 * the endpoints a clinic actually uses, printing a table so the numbers are on the record.
 * The query count is the part that does not depend on the machine: a query that grows with
 * the number of rows is an N+1, and it is caught here before a clinic with three thousand
 * appointments catches it.
 */
final class EndpointPerformanceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    /** What an endpoint may cost, in queries, at this data volume. */
    private const QUERY_CEILINGS = [
        // One query above each measured cost: an ordinary request now asks the outbox
        // whether a patient code has waited long enough to be sent, and that check is
        // one statement. It is the price of a code leaving without the patient waiting
        // on the provider, and it is paid by every request rather than by the ones that
        // carry a code.
        'appointments.list' => 20,
        'appointments.search' => 16,
        'appointments.book' => 61,
        'medical_record.read' => 17,
        'attachments.list' => 13,
        'patients.list' => 13,
        'reports.appointments' => 13,
        'reports.revenue' => 13,
        'audit_log.list' => 11,
        'patient.appointments' => 11,
    ];

    // `appointments.list` allows two more queries than it used to: the confirmation
    // grant is asked once per branch on the page (the fixture has two), which is what
    // replaced a lookup per row.
    //
    // The two visit-list endpoints allow one more each for the hours marker: the branches
    // on the page are read once, in one statement, rather than twice per branch.
    /** The budget every endpoint is held to, in milliseconds. */
    private const TIME_BUDGET_MS = 300;

    /**
     * @var array<int, array{endpoint: string, ms: float, queries: int}>
     */
    private array $measurements = [];

    private int $queryCount = 0;

    public function test_the_main_endpoints_stay_within_their_budget(): void
    {
        $context = $this->seedClinic();

        DB::listen(function (): void {
            $this->queryCount++;
        });

        $this->actingAsMember($context);

        $this->measure('appointments.list', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?per_page=25')->assertOk();
        });

        $this->measure('appointments.search', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?q='.$context['search_name'])->assertOk();
        });

        $this->actingAsMember(['member' => $context['record_doctor_user']]);

        $this->measure('medical_record.read', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['record_appointment'].'/medical-record')->assertOk();
        });

        $this->measure('attachments.list', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/medical-records/'.$context['record'].'/attachments')->assertOk();
        });

        $this->actingAsMember($context);

        $this->measure('patients.list', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/patients')->assertOk();
        });

        $from = now()->subDays(30)->toDateString();
        $to = now()->addDays(30)->toDateString();

        $this->measure('reports.appointments', function () use ($context, $from, $to): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/reports/appointments?from='.$from.'&to='.$to)->assertOk();
        });

        $this->measure('reports.revenue', function () use ($context, $from, $to): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/reports/revenue?from='.$from.'&to='.$to)->assertOk();
        });

        $this->measure('audit_log.list', function () use ($context): void {
            $this->getJson('/api/v1/providers/'.$context['provider'].'/audit-log')->assertOk();
        });

        $this->measure('appointments.book', function () use ($context): void {
            $this->postJson(
                '/api/v1/appointments',
                ['slot_id' => $context['free_slot'], 'patient_id' => $context['patient']],
                ['Idempotency-Key' => (string) Str::uuid()],
            )->assertCreated();
        });

        $this->actingAsPatient();

        $this->measure('patient.appointments', function (): void {
            $this->getJson('/api/v1/me/appointments')->assertOk();
        });

        $this->report();

        foreach ($this->measurements as $row) {
            $this->assertLessThanOrEqual(
                self::QUERY_CEILINGS[$row['endpoint']],
                $row['queries'],
                $row['endpoint'].' runs more queries than its ceiling',
            );
            $this->assertLessThan(
                self::TIME_BUDGET_MS,
                $row['ms'],
                $row['endpoint'].' takes longer than the budget',
            );
        }
    }

    private function measure(string $endpoint, callable $call): void
    {
        $this->queryCount = 0;

        $start = hrtime(true);
        $call();
        $elapsedMs = (hrtime(true) - $start) / 1_000_000;

        $this->measurements[] = [
            'endpoint' => $endpoint,
            'ms' => round($elapsedMs, 1),
            'queries' => $this->queryCount,
        ];
    }

    private function report(): void
    {
        $lines = ["\n  endpoint                time(ms)  queries  ceiling"];

        foreach ($this->measurements as $row) {
            $lines[] = sprintf(
                '  %-22s %8.1f %8d %8d',
                $row['endpoint'],
                $row['ms'],
                $row['queries'],
                self::QUERY_CEILINGS[$row['endpoint']],
            );
        }

        fwrite(STDERR, implode("\n", $lines)."\n");
    }

    /**
     * A clinic with enough rows that a missing index or a query per row shows up.
     *
     * @return array<string, string>
     */
    private function seedClinic(): array
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->makeCapabilityGrant($provider, $membership, 'finance');
        $this->makeCapabilityGrant($provider, $membership, 'clinical');
        $this->makeCapabilityGrant($provider, $membership, 'reports');
        // The budget covers the booking call too, so this member holds the grant that
        // makes one.
        $this->makeCapabilityGrant($provider, $membership, 'booking');

        // The audit trail is the supervisor's, so the member measuring it is one.
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $branches = [];

        foreach (['MAIN', 'NORTH', 'SOUTH'] as $code) {
            $branches[] = $this->makeBranch($provider, $code);
        }

        $doctors = [];
        $services = [];

        $doctorUsers = [];

        for ($i = 0; $i < 10; $i++) {
            $doctorUser = $this->makeUser();
            $doctorUsers[] = $doctorUser;
            // The provider door asks for an active membership before the clinical rule
            // even runs: the visit's doctor reads their own note, and nothing else.
            $this->makeMembership($provider, $doctorUser);
            $doctors[] = $this->makeDoctorProfile($doctorUser);
            $services[] = $this->makeService($provider, 'SVC'.$i);
        }

        $offerings = [];

        foreach ($doctors as $index => $doctor) {
            $offerings[] = $this->makeOffering($provider, $branches[$index % 3], $doctor, $services[$index]);
        }

        $patients = [];

        for ($i = 0; $i < 200; $i++) {
            $patients[] = $this->makePatient($this->makeUser());
        }

        $searchName = 'Perf Patient';
        DB::table('patients')->where('id', $patients[0])->update(['display_name' => $searchName]);

        $recordAppointment = '';

        foreach ($patients as $index => $patientId) {
            $offeringIndex = $index % count($offerings);
            $doctor = $doctors[$offeringIndex];
            $startsAt = now()->subDays(15)->addHours($index)->format('Y-m-d H:i:s');

            $appointmentId = $this->makeAppointment(
                $provider,
                $branches[$offeringIndex % 3],
                $offerings[$offeringIndex],
                $doctor,
                $patientId,
                null,
                $startsAt,
                date('Y-m-d H:i:s', strtotime($startsAt) + 1800),
            );

            if ($index < 100) {
                $this->insertRecord($provider, $appointmentId, $patientId, $doctor);
            }

            if ($index === 0) {
                $recordAppointment = $appointmentId;
            }
        }

        $record = (string) DB::table('medical_records')
            ->where('provider_id', $provider)
            ->where('appointment_id', $recordAppointment)
            ->value('id');

        for ($i = 0; $i < 3; $i++) {
            DB::table('medical_record_attachments')->insert([
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'medical_record_id' => $record,
                'appointment_id' => $recordAppointment,
                'filename' => 'scan-'.$i.'.pdf',
                'mime_type' => 'application/pdf',
                'byte_size' => 120000,
                'disk' => 'local',
                'path' => 'medical-records/'.$provider.'/'.$record.'/scan-'.$i.'.pdf',
                'checksum_sha256' => hash('sha256', (string) $i),
                'uploaded_by_user_id' => $member,
                'created_at' => now(),
            ]);
        }

        $this->seedAuditEntries($provider, $member, 200);

        $freeSlot = $this->makeSlot($provider, $branches[0], $offerings[0], 1, now()->addDays(3)->format('Y-m-d').' 11:00:00');

        return [
            'provider' => $provider,
            'member' => $member,
            'search_name' => urlencode($searchName),
            'record' => $record,
            'record_appointment' => $recordAppointment,
            // The visit's own doctor: clinical content is read by that doctor or by the
            // patient, never by a capability holder.
            'record_doctor_user' => $doctorUsers[0],
            'free_slot' => $freeSlot,
            'patient' => $patients[1],
        ];
    }

    private function insertRecord(string $provider, string $appointmentId, string $patientId, string $doctor): void
    {
        DB::table('medical_records')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'appointment_id' => $appointmentId,
            'patient_id' => $patientId,
            'doctor_profile_id' => $doctor,
            'diagnosis' => 'Seasonal allergy',
            'notes' => 'Advised antihistamine for two weeks.',
            'created_at' => now(),
        ]);
    }

    private function seedAuditEntries(string $provider, string $member, int $count): void
    {
        $rows = [];

        for ($i = 0; $i < $count; $i++) {
            $rows[] = [
                'id' => (string) Str::uuid(),
                'provider_id' => $provider,
                'actor_user_id' => $member,
                'actor_role' => 'staff',
                'action' => 'appointment.read',
                'entity_type' => 'appointment',
                'entity_id' => null,
                'branch_id' => null,
                'before_state' => null,
                'after_state' => null,
                'ip_address' => '127.0.0.1',
                'occurred_at' => now()->subMinutes($i),
            ];
        }

        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('provider_audit_log')->insert($chunk);
        }
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsMember(array $context): void
    {
        $user = User::query()->findOrFail($context['member']);

        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('performance-test')->plainTextToken);
    }

    private function actingAsPatient(): void
    {
        $userId = $this->makeUser();
        $patientId = (string) DB::table('patients')->orderBy('id')->value('id');

        DB::table('patients')->where('id', $patientId)->update(['user_id' => $userId]);

        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('performance-patient')->plainTextToken);
    }
}
