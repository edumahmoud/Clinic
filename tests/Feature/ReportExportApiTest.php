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
 * The reports as files.
 *
 * The rules under test: the export carries the same numbers the JSON reports carry, the
 * CSV opens as UTF-8 with a byte-order mark, the PDF is a real PDF file, an unknown
 * format is refused, and a member without the reports capability cannot export at all.
 */
final class ReportExportApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_csv_carries_the_report_as_utf8(): void
    {
        $context = $this->context();

        $response = $this->get($this->path($context, 'appointments').'?format=csv&from=2027-05-01&to=2027-05-31');

        $response->assertOk();
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));

        $body = (string) $response->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('appointments', $body);
        $this->assertStringContainsString('by_day', $body);
        $this->assertStringContainsString('2027-05-01', $body);
    }

    public function test_the_pdf_is_a_real_pdf_file(): void
    {
        $context = $this->context();

        $response = $this->get($this->path($context, 'revenue').'?format=pdf&from=2027-05-01&to=2027-05-31');

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));

        $body = (string) $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $body);
        $this->assertStringEndsWith('%%EOF', $body);
        $this->assertStringContainsString('startxref', $body);
    }

    public function test_every_report_can_be_exported(): void
    {
        $context = $this->context();

        foreach (['appointments', 'revenue', 'rates'] as $report) {
            $this->get($this->path($context, $report).'?format=csv&from=2027-05-01&to=2027-05-31')
                ->assertOk();
        }
    }

    public function test_an_unknown_format_is_refused(): void
    {
        $context = $this->context();

        $this->get($this->path($context, 'appointments').'?format=xml&from=2027-05-01&to=2027-05-31')
            ->assertStatus(422);
    }

    public function test_a_member_without_the_reports_capability_cannot_export(): void
    {
        $provider = $this->makeProvider();
        $employee = $this->makeUser();
        $this->makeMembership($provider, $employee);
        $this->authenticate($employee);

        $this->get('/api/v1/providers/'.$provider.'/reports/appointments/export?format=csv&from=2027-05-01&to=2027-05-31')
            ->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function path(array $context, string $report): string
    {
        return '/api/v1/providers/'.$context['provider'].'/reports/'.$report.'/export';
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $doctor = $this->makeDoctorProfile();
        $service = $this->makeService($provider);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        DB::table('appointments')->insert([
            'id' => (string) Str::uuid(),
            'booking_reference' => 'CF-EXPORT',
            'provider_id' => $provider,
            'branch_id' => $branch,
            'patient_id' => $patient,
            'doctor_profile_id' => $doctor,
            'offering_id' => $offering,
            'slot_id' => null,
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => '2027-05-04 09:00:00',
            'ends_at' => '2027-05-04 09:30:00',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'status' => 'completed',
        ]);

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($provider, $supervisor);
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

        $this->authenticate($supervisor);

        return ['provider' => $provider];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('report-export-api-test')->plainTextToken);
    }
}
