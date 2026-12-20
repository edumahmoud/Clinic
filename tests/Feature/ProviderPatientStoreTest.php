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
 * A walk-in is registered by the desk, and the phone number they type must not become a
 * way to read another clinic's patient.
 *
 * The patient list a provider sees is derived from its own appointments, so the register
 * route follows the same rule: a number that belongs to somebody who has never been seen
 * here answers "not found", and only a patient this provider already knows is answered
 * with their record.
 */
final class ProviderPatientStoreTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_patient_of_another_clinic_is_not_revealed_by_their_phone(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        // Somebody who belongs to another clinic, through a visit there.
        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'OTHER');
        $otherDoctor = $this->makeDoctorProfile($this->makeUser());
        $otherOffering = $this->makeOffering($otherProvider, $otherBranch, $otherDoctor, $this->makeService($otherProvider));
        $otherPatient = $this->makePatient();
        DB::table('patients')->where('id', $otherPatient)->update(['phone' => '01000000009']);

        $this->makeAppointment($otherProvider, $otherBranch, $otherOffering, $otherDoctor, $otherPatient, null);

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        $response = $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'Walk In',
            'phone' => '01000000009',
        ]);

        $response->assertNotFound();
        $response->assertJsonPath('reason', 'patient_not_found');
        $response->assertJsonMissing(['display_name' => 'Fixture Patient']);
    }

    public function test_a_patient_this_clinic_already_knows_is_answered_with_their_record(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        $branch = $this->makeBranch($provider, 'MAIN');
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patient = $this->makePatient();
        DB::table('patients')->where('id', $patient)->update(['phone' => '01000000010']);

        $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'Same Person',
            'phone' => '01000000010',
        ])
            ->assertOk()
            ->assertJsonPath('existing', true)
            ->assertJsonPath('patient.id', $patient);

        $this->assertSame(1, DB::table('patients')->where('phone', '01000000010')->count());
    }

    public function test_the_desk_registers_a_patient_it_has_never_seen(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        $response = $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'New Walk In',
            'phone' => '01000000011',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('existing', false);

        $id = (string) $response->json('patient.id');

        $this->assertSame('New Walk In', (string) DB::table('patients')->where('id', $id)->value('display_name'));
        $this->assertNull(DB::table('patients')->where('id', $id)->value('user_id'));
    }

    public function test_a_member_without_the_operations_grant_cannot_register_anybody(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($provider, $member);

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'Walk In',
            'phone' => '01000000012',
        ])->assertForbidden();

        $this->assertSame(0, DB::table('patients')->where('phone', '01000000012')->count());
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function memberWithOperations(): array
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);

        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'capability' => 'operations',
            'branch_id' => null,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$provider, $member];
    }
}
