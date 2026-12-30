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
 * The two gates that now sit on real routes.
 *
 * G-05 guards clinical entry and G-06 guards the appointment transition. Both ship
 * closed and are opened by environment variable; this suite opens them, as .env.example
 * does for local and CI. Closing one refuses the request with 503 and the decision that
 * is missing, and touches nothing else.
 */
final class LaunchGateRouteTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_both_gates_are_open_in_this_environment(): void
    {
        // No override here: phpunit.xml opens them, exactly as .env.example does. The
        // shipped default in config/gates.php is closed.
        $this->assertTrue((bool) config('gates.G-05.enabled'));
        $this->assertTrue((bool) config('gates.G-06.enabled'));
        $this->assertFalse((bool) config('gates.G-01.enabled'));
        $this->assertFalse((bool) config('gates.G-07.enabled'));

        $context = $this->context();

        // Clinical entry works - on a visit the doctor has opened, which is what the
        // note is written on.
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'in_progress']);
        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        // And the appointment transition works. The visit goes back to a booking first:
        // the note was written on a visit the doctor had opened, and check-in is the step
        // that comes before that.
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'confirmed']);
        $this->authenticate($context['supervisor']);
        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/check-in")
            ->assertOk()
            ->assertJsonPath('status', 'checked_in');
    }

    public function test_closing_g06_refuses_the_appointment_transition_only(): void
    {
        $context = $this->context();

        config(['gates.G-06.enabled' => false]);

        $this->authenticate($context['supervisor']);

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/check-in")
            ->assertStatus(503);

        // The rest of the provider surface is untouched.
        $this->getJson("/api/v1/providers/{$context['provider']}/appointments")->assertOk();

        config(['gates.G-06.enabled' => true]);

        $this->postJson("/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/check-in")
            ->assertOk();
    }

    public function test_closing_g05_refuses_writing_a_clinical_note_but_not_reading_it(): void
    {
        $context = $this->context();
        // The doctor has opened the visit: the note is written on a visit that started.
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'in_progress']);

        $this->authenticate($context['doctor_user']);
        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertCreated();

        config(['gates.G-05.enabled' => false]);

        $this->postJson($this->recordPath($context), ['diagnosis' => 'Pharyngitis'])->assertStatus(503);
        $this->postJson("/api/v1/providers/{$context['provider']}/medical-records/".Str::uuid().'/corrections', [
            'notes' => 'Correction',
        ])->assertStatus(503);

        // Reading the note is not clinical entry.
        $this->getJson($this->recordPath($context))->assertOk();
    }

    /**
     * @return array{provider: string, appointment: string, doctor_user: string, supervisor: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $patient = $this->makePatient();

        $supervisor = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $supervisor);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, $this->justHappened());

        return [
            'provider' => $provider,
            'appointment' => $appointment,
            'doctor_user' => $doctorUser,
            'supervisor' => $supervisor,
        ];
    }

    /**
     * @param  array{provider: string, appointment: string}  $context
     */
    private function recordPath(array $context): string
    {
        return "/api/v1/providers/{$context['provider']}/appointments/{$context['appointment']}/medical-record";
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('launch-gate-test')->plainTextToken);
    }
}
