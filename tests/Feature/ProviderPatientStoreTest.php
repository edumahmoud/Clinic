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

        // The match is acknowledged without the record: no name, no id, only the fact
        // that this number is known and needs the desk to verify the person.
        $response->assertOk();
        $response->assertJsonPath('requires_link', true);
        $response->assertJsonMissing(['display_name' => 'Fixture Patient']);
        $this->assertSame(0, DB::table('provider_patient_links')->count());
    }

    public function test_the_link_is_written_only_after_the_desk_confirms_the_person(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        $otherProvider = $this->makeProvider();
        $otherBranch = $this->makeBranch($otherProvider, 'OTHER');
        $otherDoctor = $this->makeDoctorProfile($this->makeUser());
        $otherOffering = $this->makeOffering($otherProvider, $otherBranch, $otherDoctor, $this->makeService($otherProvider));
        $otherPatient = $this->makePatient();
        DB::table('patients')->where('id', $otherPatient)->update(['phone' => '01000000013']);
        $this->makeAppointment($otherProvider, $otherBranch, $otherOffering, $otherDoctor, $otherPatient, null);

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        // The preview answers with the name and writes nothing: reading a stranger's name
        // and deciding to link them are two requests, not one.
        $preview = $this->postJson('/api/v1/providers/'.$provider.'/patients/link/preview', ['phone' => '01000000013'])
            ->assertOk()
            ->assertJsonPath('patient.display_name', 'Fixture Patient');

        $this->assertSame(0, DB::table('provider_patient_links')->count());

        // The confirm writes the link, and only for the token the preview issued.
        $this->postJson('/api/v1/providers/'.$provider.'/patients/link', [])
            ->assertStatus(422);

        $this->postJson('/api/v1/providers/'.$provider.'/patients/link', ['phone' => '01000000013', 'confirmed' => true])
            ->assertStatus(422);

        $this->assertSame(0, DB::table('provider_patient_links')->count());

        $this->postJson('/api/v1/providers/'.$provider.'/patients/link', ['token' => (string) $preview->json('token')])
            ->assertOk()
            ->assertJsonPath('linked', true)
            ->assertJsonPath('patient.id', $otherPatient);

        $link = DB::table('provider_patient_links')->where('provider_id', $provider)->first();

        $this->assertNotNull($link);
        $this->assertSame($otherPatient, (string) $link->patient_id);
        $this->assertSame($member, (string) $link->linked_by);
        $this->assertNotNull($link->created_at);

        // Once linked, the same phone is answered with the record, without a second row.
        $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'Walk In',
            'phone' => '01000000013',
        ])
            ->assertOk()
            ->assertJsonPath('existing', true)
            ->assertJsonPath('patient.id', $otherPatient);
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

    public function test_a_phone_that_belongs_to_an_account_is_linked_not_duplicated(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        // Somebody who registered from the app: their patient row carries a login.
        $registered = $this->makePatient($this->makeUser());
        DB::table('patients')->where('id', $registered)->update(['phone' => '01000000021']);

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        // The desk registering a walk-in with that number is answered with the link flow,
        // not with a second patient row the person's own account would never see.
        $this->postJson('/api/v1/providers/'.$provider.'/patients', [
            'display_name' => 'Walk In',
            'phone' => '01000000021',
        ])
            ->assertOk()
            ->assertJsonPath('requires_link', true);

        $this->assertSame(1, DB::table('patients')->where('phone', '01000000021')->count());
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

    public function test_the_same_number_twice_makes_one_patient_not_two(): void
    {
        [$provider, $member] = $this->memberWithOperations();

        $this->withToken((string) User::query()->findOrFail($member)->createToken('patient-store')->plainTextToken);

        $body = ['display_name' => 'Walk In', 'phone' => '01000000021'];

        $first = $this->postJson('/api/v1/providers/'.$provider.'/patients', $body)->assertCreated();
        $first->assertJsonPath('existing', false);

        $id = (string) $first->json('patient.id');

        // The second press - a double click, or a retry after a dropped answer - is the
        // same person, not a second record. The lookup and the insert are one transaction
        // and the lookup holds the row lock, so two requests that arrive together queue
        // behind each other instead of both inserting.
        $second = $this->postJson('/api/v1/providers/'.$provider.'/patients', $body)->assertOk();
        $second->assertJsonPath('existing', true);
        $second->assertJsonPath('patient.id', $id);

        $this->assertSame(1, DB::table('patients')->where('phone', '01000000021')->count());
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
