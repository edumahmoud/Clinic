<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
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

        $url = URL::temporarySignedRoute(
            'patients.photo.show',
            now()->addMinutes(5),
            ['patient' => $patient, 'v' => 'abc123'],
        );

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

        $url = URL::temporarySignedRoute(
            'patients.photo.show',
            now()->subMinute(),
            ['patient' => $patient, 'v' => 'abc123'],
        );

        $this->getJson($url)->assertForbidden();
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
