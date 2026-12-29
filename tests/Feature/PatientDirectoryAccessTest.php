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
 * Who reaches the centre's patients, and how.
 *
 * The manager, the call centre and a doctor read the directory; the desk looks one person
 * up by the number it was given and adds one it has never seen; the accountant reaches none
 * of it. A refusal is a refusal - 403 with a reason - never an empty page: a screen cannot
 * tell "you may not see this" from "there are none" when both answer with a list.
 */
final class PatientDirectoryAccessTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_manager_the_call_centre_and_a_doctor_read_the_directory(): void
    {
        $provider = $this->clinic();

        $this->actAs($this->memberAt($provider, 'supervisor', 'provider_supervisor', []));

        $this->getJson('/api/v1/providers/'.$provider.'/patients')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.display_name', 'Fixture Patient');

        $this->actAs($this->memberAt($provider, 'call_center', 'booking_employee', ['booking', 'calls']));

        $this->getJson('/api/v1/providers/'.$provider.'/patients')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actAs($this->memberAt($provider, 'doctor', 'doctor', ['clinical']));

        $this->getJson('/api/v1/providers/'.$provider.'/patients')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_the_desk_finds_a_person_by_number_and_never_by_name(): void
    {
        $provider = $this->clinic();
        $this->actAs($this->memberAt($provider, 'reception', 'booking_employee', ['booking', 'operations', 'collection']));

        // The number it was given over the phone answers with the person.
        $this->getJson('/api/v1/providers/'.$provider.'/patients?q=01000000009')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.display_name', 'Fixture Patient');

        // No query is a request for the directory, and a name is the directory by another
        // route: neither is the desk's to read.
        $this->getJson('/api/v1/providers/'.$provider.'/patients')
            ->assertForbidden()
            ->assertJsonPath('reason', 'phone_lookup_required');

        $this->getJson('/api/v1/providers/'.$provider.'/patients?q=Fixture')
            ->assertForbidden()
            ->assertJsonPath('reason', 'phone_lookup_required');

        // A fragment is not a number: it would answer with a page of strangers.
        $this->getJson('/api/v1/providers/'.$provider.'/patients?q=0100')
            ->assertForbidden()
            ->assertJsonPath('reason', 'phone_lookup_required');
    }

    /**
     * One line, written the ways people write it.
     *
     * The centre stores E.164, the desk reads out the local number, and a phone keyboard
     * set to Arabic answers in Arabic-Indic digits. All of them are the same line, and a
     * lookup that answers only one of them is a desk that cannot find the person on the
     * phone.
     */
    public function test_the_desk_finds_the_person_however_the_number_is_written(): void
    {
        $provider = $this->clinic();
        $this->actAs($this->memberAt($provider, 'reception', 'booking_employee', ['booking', 'operations', 'collection']));

        // The stored shape the centre actually keeps: the country code and a plus.
        DB::table('patients')->update(['phone' => '+201000000009']);

        foreach (['01000000009', '+201000000009', '201000000009', '٠١٠٠٠٠٠٠٠٠٩'] as $typed) {
            $this->getJson('/api/v1/providers/'.$provider.'/patients?q='.urlencode($typed))
                ->assertOk()
                ->assertJsonCount(1, 'data')
                ->assertJsonPath('data.0.display_name', 'Fixture Patient');
        }
    }

    public function test_the_accountant_reaches_no_patient_at_all(): void
    {
        $provider = $this->clinic();
        $this->actAs($this->memberAt($provider, 'accountant', 'accountant', ['finance', 'collection', 'reports']));

        $this->getJson('/api/v1/providers/'.$provider.'/patients')
            ->assertForbidden()
            ->assertJsonPath('reason', 'patient_directory_forbidden');

        // Not by number either: a lookup is the desk's, not the money's.
        $this->getJson('/api/v1/providers/'.$provider.'/patients?q=01000000009')
            ->assertForbidden()
            ->assertJsonPath('reason', 'patient_directory_forbidden');
    }

    public function test_the_manager_the_call_centre_and_the_desk_can_add_a_patient(): void
    {
        $provider = $this->clinic();

        $posts = [
            ['supervisor', 'provider_supervisor', []],
            ['call_center', 'booking_employee', ['booking', 'calls']],
            ['reception', 'booking_employee', ['booking', 'operations', 'collection']],
        ];

        foreach ($posts as $index => [$post, $role, $capabilities]) {
            $this->actAs($this->memberAt($provider, $post, $role, $capabilities));

            $this->postJson('/api/v1/providers/'.$provider.'/patients', [
                'display_name' => 'Walk In '.$post,
                'phone' => '0100000010'.$index,
            ])
                ->assertCreated()
                ->assertJsonPath('patient.display_name', 'Walk In '.$post)
                ->assertJsonPath('existing', false);
        }

        $this->assertSame(4, DB::table('patients')->count());
    }

    /** A centre that has seen one patient, reachable on a known number. */
    private function clinic(): string
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider, 'MAIN');
        $doctor = $this->makeDoctorProfile($this->makeUser());
        $offering = $this->makeOffering($provider, $branch, $doctor, $this->makeService($provider));
        $patient = $this->makePatient();

        DB::table('patients')->where('id', $patient)->update(['phone' => '01000000009']);

        $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null);

        return $provider;
    }

    /**
     * A member hired into one post, holding that post's grants.
     *
     * @param  array<int, string>  $capabilities
     */
    private function memberAt(string $provider, string $post, string $role, array $capabilities): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_memberships')->where('id', $membership)->update(['post' => $post]);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($capabilities as $capability) {
            $this->makeCapabilityGrant($provider, $membership, $capability);
        }

        return $user;
    }

    private function actAs(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('patient-directory')->plainTextToken);
    }
}
