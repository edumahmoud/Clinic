<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The centre sets the faces and the pictures its patients see.
 *
 * What is checked: a supervisor uploads a doctor's face and a service's picture, the row is
 * written and the versioned address comes back, the picture is served from that address,
 * replacing it changes the address, removing it takes the row away, and a member who is not
 * a supervisor cannot write either - nor can a supervisor of another centre.
 */
final class ProviderPhotoUploadTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_supervisor_sets_a_doctors_face(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $doctorUser = $this->makeUser();
        $this->makeMembership($provider, $doctorUser);
        $doctor = $this->makeDoctorProfile($doctorUser);

        $answer = $this->post("/api/v1/providers/{$provider}/doctors/{$doctor}/photo", [
            'photo' => $this->picture(),
        ])->assertOk();

        $path = (string) $answer->json('photo_url');

        $this->assertNotSame('', $path);
        $this->assertSame(1, DB::table('user_avatars')->where('user_id', $doctorUser)->count());

        // The address the marketplace publishes is the address that serves the bytes.
        $served = $this->get('/api/v1/doctors/'.$doctor.'/photo')->assertOk();
        $this->assertSame(function_exists('imagewebp') ? 'image/webp' : 'image/png', $served->headers->get('Content-Type'));

        // A second picture is a second address, so no screen keeps the old face.
        $again = (string) $this->post("/api/v1/providers/{$provider}/doctors/{$doctor}/photo", [
            'photo' => $this->picture('other', 64),
        ])->assertOk()->json('photo_url');

        $this->assertNotSame($path, $again);

        $this->delete("/api/v1/providers/{$provider}/doctors/{$doctor}/photo")->assertOk();
        $this->assertSame(0, DB::table('user_avatars')->where('user_id', $doctorUser)->count());
        $this->get('/api/v1/doctors/'.$doctor.'/photo')->assertNotFound();
    }

    public function test_a_supervisor_sets_a_picture_for_each_service(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $service = $this->makeService($provider);

        $answer = $this->post("/api/v1/providers/{$provider}/services/{$service}/photo", [
            'photo' => $this->picture(),
        ])->assertOk();

        $this->assertNotSame('', (string) $answer->json('photo_url'));
        $this->assertSame(1, DB::table('service_photos')->where('provider_service_id', $service)->count());

        $this->get('/api/v1/services/'.$service.'/photo')->assertOk()->assertHeader('Content-Type', function_exists('imagewebp') ? 'image/webp' : 'image/png');

        $this->delete("/api/v1/providers/{$provider}/services/{$service}/photo")->assertOk();
        $this->assertSame(0, DB::table('service_photos')->where('provider_service_id', $service)->count());
    }

    public function test_a_supervisor_sets_a_picture_for_each_specialty(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $specialty = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialty,
            'provider_id' => $provider,
            'name' => 'تقويم',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $path = (string) $this->post("/api/v1/providers/{$provider}/specialties/{$specialty}/photo", [
            'photo' => $this->picture(),
        ])->assertOk()->json('photo_url');

        $this->assertNotSame('', $path);
        $this->assertSame(1, DB::table('specialty_photos')->where('specialty_id', $specialty)->count());

        // The address serves the bytes, and both reads carry it: the console's list and the
        // one the app draws from.
        $this->get('/api/v1/specialties/'.$specialty.'/photo')->assertOk()->assertHeader('Content-Type', function_exists('imagewebp') ? 'image/webp' : 'image/png');

        $console = collect((array) $this->getJson("/api/v1/providers/{$provider}/specialties")->assertOk()->json('data'))
            ->firstWhere('id', $specialty);
        $this->assertSame($path, $console['photo_url'] ?? null);

        $market = collect((array) $this->getJson("/api/v1/marketplace/providers/{$provider}/specialties")->assertOk()->json('data'))
            ->firstWhere('id', $specialty);
        $this->assertSame($path, $market['photo_url'] ?? null);

        // A second picture is a second address, and removing it takes the row away.
        $again = (string) $this->post("/api/v1/providers/{$provider}/specialties/{$specialty}/photo", [
            'photo' => $this->picture('other', 64),
        ])->assertOk()->json('photo_url');
        $this->assertNotSame($path, $again);

        $this->delete("/api/v1/providers/{$provider}/specialties/{$specialty}/photo")->assertOk();
        $this->assertSame(0, DB::table('specialty_photos')->where('specialty_id', $specialty)->count());
    }

    public function test_a_member_who_is_not_a_supervisor_cannot_set_either(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $doctor = $this->makeDoctorProfile($this->makeUser());
        $service = $this->makeService($provider);

        $this->authenticate($member);

        $this->post("/api/v1/providers/{$provider}/doctors/{$doctor}/photo", ['photo' => $this->picture()])
            ->assertForbidden();
        $this->post("/api/v1/providers/{$provider}/services/{$service}/photo", ['photo' => $this->picture()])
            ->assertForbidden();

        $this->assertSame(0, DB::table('user_avatars')->count());
        $this->assertSame(0, DB::table('service_photos')->count());
    }

    public function test_another_centres_doctor_and_service_are_not_this_centres_to_touch(): void
    {
        $provider = $this->makeProvider();
        $other = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $stranger = $this->makeDoctorProfile($this->makeUser());
        $strangerService = $this->makeService($other);

        $this->post("/api/v1/providers/{$provider}/doctors/{$stranger}/photo", ['photo' => $this->picture()])
            ->assertNotFound();
        $this->post("/api/v1/providers/{$provider}/services/{$strangerService}/photo", ['photo' => $this->picture()])
            ->assertNotFound();
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $service = $this->makeService($provider);

        $this->post("/api/v1/providers/{$provider}/services/{$service}/photo", [
            'photo' => UploadedFile::fake()->create('notes.pdf', 20, 'application/pdf'),
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('service_photos')->count());
    }

    /** A real one-pixel PNG, so the image rules accept it for the reason a real file is. */
    private function picture(string $suffix = 'one', int $side = 40): UploadedFile
    {
        // The address carries a checksum of the bytes, so a "different" picture has to be
        // different bytes: two images of the same size and name are the same picture.
        return UploadedFile::fake()->image($suffix.'.png', $side, $side);
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('provider-photo-test')->plainTextToken);
    }
}
