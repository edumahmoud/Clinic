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
 * Somebody who registers at a centre and has not been seen yet.
 *
 * The account is this centre's from the link the sign-up writes, not from a booking that
 * may never happen. The row that comes from a link alone is the customers list's - the
 * manager's and the call centre's - and not the desk's, whose reach is one number: it is
 * answered with a name and nothing it can open, because "no such patient" about a person
 * who has just registered is a lie the desk then argues with on the phone.
 */
final class RegisteredPatientWithoutVisitTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PASSWORD = 'Patient!Passw0rd2026';

    protected function setUp(): void
    {
        parent::setUp();

        $this->acceptProviderMessages();
    }

    public function test_a_sign_up_that_names_a_centre_links_the_account_to_it(): void
    {
        $provider = $this->clinic();

        [$user, $patient] = $this->register('01112223344', $provider);

        $link = DB::table('provider_patient_links')
            ->where('provider_id', $provider)
            ->where('patient_id', $patient)
            ->first();

        $this->assertNotNull($link, 'the account is this centre\'s from the sign-up');
        $this->assertSame('registered', (string) $link->reason);
        $this->assertNull($link->linked_by, 'nobody at the centre linked them: they linked themselves');
        $this->assertSame($user, (string) DB::table('patients')->where('id', $patient)->value('user_id'));
    }

    public function test_the_manager_and_the_call_centre_see_a_registered_patient_with_no_visit(): void
    {
        $provider = $this->clinic();
        [, $patient] = $this->register('01000000001', $provider);

        $this->actAs($this->memberAt($provider, 'supervisor', 'provider_supervisor', []));

        $manager = $this->getJson('/api/v1/providers/'.$provider.'/patients')->assertOk();
        $row = collect($manager->json('data'))->firstWhere('patient_id', $patient);

        $this->assertNotNull($row, 'the manager sees the person who registered');
        $this->assertTrue($row['registered_no_visit']);
        $this->assertSame(0, $row['appointment_count']);

        // The filter the screen draws is the API's own answer, not a screen-side hide.
        $only = $this->getJson('/api/v1/providers/'.$provider.'/patients?visits=none')->assertOk();
        $this->assertCount(1, $only->json('data'));
        $this->assertSame($patient, $only->json('data.0.patient_id'));

        $this->actAs($this->memberAt($provider, 'call_center', 'booking_employee', ['booking', 'calls']));

        $callCentre = $this->getJson('/api/v1/providers/'.$provider.'/patients')->assertOk();
        $row = collect($callCentre->json('data'))->firstWhere('patient_id', $patient);

        $this->assertNotNull($row, 'the call centre works the customers list, so it sees the account');
        $this->assertTrue($row['registered_no_visit']);
    }

    public function test_the_desk_is_told_the_account_exists_and_given_nothing_to_open(): void
    {
        $provider = $this->clinic();
        [, $patient] = $this->register('01112223344', $provider);

        $this->actAs($this->memberAt($provider, 'reception', 'booking_employee', ['booking', 'operations']));

        $answer = $this->getJson('/api/v1/providers/'.$provider.'/patients?q=01112223344')->assertOk();

        $this->assertCount(1, $answer->json('data'));
        $this->assertNull($answer->json('data.0.patient_id'));
        $this->assertTrue($answer->json('data.0.registered_no_visit'));
        $this->assertSame('مسجل جديد', (string) $answer->json('data.0.display_name'));

        // And the file itself stays shut: the desk holds a number, not a patient.
        $this->getJson('/api/v1/providers/'.$provider.'/patients/'.$patient)
            ->assertNotFound()
            ->assertJsonPath('reason', 'patient_not_found');

        // The manager and the call centre own that record and open it.
        $this->actAs($this->memberAt($provider, 'supervisor', 'provider_supervisor', []));

        $this->getJson('/api/v1/providers/'.$provider.'/patients/'.$patient)
            ->assertOk()
            ->assertJsonPath('patient.id', $patient);

        $this->actAs($this->memberAt($provider, 'call_center', 'booking_employee', ['booking', 'calls']));

        $this->getJson('/api/v1/providers/'.$provider.'/patients/'.$patient)
            ->assertOk()
            ->assertJsonPath('patient.id', $patient);
    }

    public function test_a_sign_up_with_no_centre_named_links_to_the_deployment_centre(): void
    {
        $provider = $this->clinic();

        // One centre per deployment: the sign-up is that centre's without naming it.
        config(['clinic.provider_id' => $provider]);

        [, $patient] = $this->register('01112223344', null);

        $this->assertSame(1, DB::table('provider_patient_links')->where('patient_id', $patient)->count());
        $this->assertSame($provider, (string) DB::table('provider_patient_links')->where('patient_id', $patient)->value('provider_id'));
    }

    public function test_a_deployment_that_cannot_say_which_centre_links_nothing(): void
    {
        $this->clinic();
        $this->makeProvider();

        // No centre named in the environment and two in the table: the deployment cannot
        // answer, and a guess would file a patient under a clinic they never spoke to.
        config(['clinic.provider_id' => null]);

        $this->register('01112223344', null);

        $this->assertSame(0, DB::table('provider_patient_links')->count());
    }

    /** A centre with one visit on it, so the directory has something to be a directory of. */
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
     * A patient registers from the app, naming the centre they signed up at.
     *
     * @return array{0: string, 1: string} the user id and the patient id
     */
    private function register(string $phone, ?string $provider): array
    {
        $payload = [
            'name' => 'مسجل جديد',
            'phone' => $phone,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1994-02-11',
        ];

        if ($provider !== null) {
            $payload['provider_id'] = $provider;
        }

        $started = $this->postJson('/api/v1/auth/patient/register', $payload)->assertAccepted();

        $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => (string) $started->json('phone'),
            'code' => (string) $started->json('demo_code'),
        ])->assertCreated();

        $normalized = (string) $started->json('phone');
        $user = (string) DB::table('users')->where('phone', $normalized)->value('id');
        $patient = (string) DB::table('patients')->where('user_id', $user)->value('id');

        $this->assertNotSame('', $user);
        $this->assertNotSame('', $patient);

        return [$user, $patient];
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

        $this->withToken((string) $user->createToken('registered-patient')->plainTextToken);
    }
}
