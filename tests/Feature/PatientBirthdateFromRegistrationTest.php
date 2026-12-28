<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The date of birth the app takes at sign-up, read back where the app reads it.
 *
 * Sign-up wrote the date into one column and the profile read another, so a patient
 * who gave their birth date at sign-up found the field empty the next time the app
 * asked - and only a second, manual entry filled it. One column now: the account
 * stores it where the profile, the login answer and the desk's record all look.
 */
final class PatientBirthdateFromRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Patient!Passw0rd2026';

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers 200 only when the code went: a provider that takes it.
        $this->acceptProviderMessages();
    }

    public function test_the_birthdate_given_at_sign_up_is_the_one_the_profile_reads(): void
    {
        // A number the demo door answers with its code, so the second step can be taken.
        $phone = '0100 123 4567';

        $started = $this->postJson('/api/v1/auth/patient/register', [
            'name' => 'سلمى عادل',
            'phone' => $phone,
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'birthdate' => '1993-02-17',
        ])->assertAccepted();

        $verified = $this->postJson('/api/v1/auth/patient/register/verify', [
            'phone' => $phone,
            'code' => (string) $started->json('demo_code'),
        ])->assertCreated();

        $patientId = (string) $verified->json('patient.id');
        $this->assertNotSame('', $patientId);

        // The date is stored in the column the rest of the product reads.
        $this->assertSame(
            '1993-02-17',
            substr((string) DB::table('patients')->where('id', $patientId)->value('date_of_birth'), 0, 10),
            'the account stores the date of birth where the profile looks for it',
        );

        // And the profile the app opens afterwards carries it, with no second entry.
        $token = (string) $verified->json('token');

        $this->withHeaders(['Authorization' => 'Bearer '.$token])
            ->getJson('/api/v1/patient/profile')
            ->assertOk()
            ->assertJsonPath('patient.birthdate', '1993-02-17')
            ->assertJsonStructure(['patient' => ['age']]);
    }
}
