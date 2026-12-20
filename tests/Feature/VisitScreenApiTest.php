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
 * The screen behind a row on the desk's list.
 *
 * It says the same things the row says — who, when, where, and what is owed — and it
 * holds no clinical content: the note, the diagnosis and the plan belong to the visit's
 * doctor, not to the counter.
 */
final class VisitScreenApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_reads_one_visit_of_its_own_centre(): void
    {
        $context = $this->context();
        $this->actAsDesk($context);

        $response = $this->getJson($this->path($context));

        $response->assertOk();
        $response->assertJsonPath('data.id', $context['appointment']);
        $response->assertJsonStructure(['data' => [
            'id', 'patient_name', 'starts_at', 'status', 'branch_name', 'doctor_name', 'payment_state',
        ]]);

        // Nothing clinical leaves through this door.
        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('medical_record', $body);
        $this->assertStringNotContainsString('diagnosis', $body);
    }

    public function test_a_member_without_the_operations_grant_is_refused(): void
    {
        $context = $this->context();

        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'clinical');
        $this->authenticate($context['member']);

        $this->getJson($this->path($context))->assertForbidden();
    }

    public function test_another_centres_visit_is_refused(): void
    {
        $context = $this->context();
        $other = $this->context();
        $this->actAsDesk($context);

        // A member of one centre is not a member of the other, so the refusal comes
        // before the visit is even looked up: 403, not a 404 that pretends it exists.
        $this->getJson('/api/v1/providers/'.$other['provider'].'/appointments/'.$other['appointment'])
            ->assertForbidden();
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actAsDesk(array $context): void
    {
        $membership = $this->makeMembership($context['provider'], $context['member']);
        $this->grantOn($context['provider'], $membership, 'operations', $context['branch']);
        $this->authenticate($context['member']);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function path(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'];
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
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'appointment' => $appointment,
            'member' => $this->makeUser(),
        ];
    }

    /** A capability granted on one branch, which is how a desk clerk is employed. */
    private function grantOn(string $provider, string $membership, string $capability, string $branch): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => $capability,
            'branch_id' => $branch,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('visit-screen-test')->plainTextToken);
    }
}
