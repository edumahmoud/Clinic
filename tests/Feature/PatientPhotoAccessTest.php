<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A patient's face is not public.
 *
 * The picture used to be answered to anyone holding the patient id, with a day of
 * public caching. A patient id travels through every clinic that has seen the person,
 * so the id was never the credential: the bytes are handed out only through a short
 * signed link, and no shared cache keeps a copy.
 */
final class PatientPhotoAccessTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_picture_is_refused_without_a_signed_link(): void
    {
        $patient = $this->makePatient();
        $this->givePhoto($patient);

        $this->getJson('/api/v1/patients/'.$patient.'/photo')->assertForbidden();
    }

    public function test_a_signed_link_hands_the_bytes_and_is_never_publicly_cached(): void
    {
        $patient = $this->makePatient();
        $this->givePhoto($patient);

        $url = route('patients.photo.show', [
            'patient' => $patient,
            'v' => 'abc123',
            'token' => $this->token($patient, 5),
        ]);

        $response = $this->get($url);

        $response->assertOk();
        $this->assertSame('image/png', $response->headers->get('Content-Type'));

        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringNotContainsString('public', $cache);
        $this->assertStringContainsString('private', $cache);
    }

    public function test_a_link_that_has_expired_is_refused(): void
    {
        $patient = $this->makePatient();
        $this->givePhoto($patient);

        $url = route('patients.photo.show', [
            'patient' => $patient,
            'v' => 'abc123',
            'token' => $this->token($patient, -1),
        ]);

        $this->getJson($url)->assertForbidden();
    }

    /**
     * The link's credential, minted the way the server mints it.
     */
    private function token(string $patientId, int $minutes): string
    {
        return Crypt::encryptString(json_encode([
            'patient_id' => $patientId,
            'expires_at' => now()->addMinutes($minutes)->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    private function givePhoto(string $patientId): void
    {
        DB::table('patient_photos')->insert([
            'id' => (string) Str::uuid(),
            'patient_id' => $patientId,
            'mime_type' => 'image/png',
            'byte_size' => 8,
            'bytes_base64' => base64_encode("\x89PNG\r\n\x1a\n"),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
