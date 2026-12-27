<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\PatientPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * What the app needs from the server that it could not get before: the category chips,
 * a doctor's face, no time that has already passed, a booking door that reads the same
 * proof of the number as everything else, and a picture on the account.
 */
final class PatientServerFixesTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        // The door answers 200 only when the code went: a provider that takes it.
        $this->acceptProviderMessages();

        // A test that builds «today» and then reads it back owns the clock. The API
        // answers the day in the branch's timezone, and between midnight and two in the
        // morning in Cairo that day is not the UTC one the fixture wrote. A fixed midday
        // instant keeps the two in agreement whatever hour the suite runs at.
        // Both clocks: `now()` is the mutable one the fixtures write with, and the
        // controller asks the immutable one for the day it is answering about. Pinning
        // one and not the other leaves the visit on one day and the question on another.
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    public function test_the_offerings_carry_the_categories_and_the_doctor_face(): void
    {
        $context = $this->context();

        $category = (string) Str::uuid();
        DB::table('service_categories')->insert([
            'id' => $category,
            'provider_id' => $context['provider'],
            'name' => 'تقويم',
            'sort_order' => 3,
            'is_active' => true,
        ]);
        DB::table('provider_services')->where('id', $context['service'])->update(['category_id' => $category]);

        DB::table('doctor_profiles')->where('id', $context['doctor'])->update([
            'gender' => 'female',
            'photo_url' => 'https://cdn.example.test/salma.jpg',
        ]);

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers/'.$context['provider'].'/offerings');

        $response->assertOk();
        $response->assertJsonPath('categories.0.id', $category);
        $response->assertJsonPath('categories.0.name', 'تقويم');
        $response->assertJsonPath('categories.0.sort_order', 3);
        $response->assertJsonPath('offerings.0.category_id', $category);
        $response->assertJsonPath('offerings.0.doctor_gender', 'female');
        $response->assertJsonPath('offerings.0.doctor_avatar_url', 'https://cdn.example.test/salma.jpg');
        $response->assertJsonPath('offerings.0.doctor.avatar_url', 'https://cdn.example.test/salma.jpg');
    }

    public function test_availability_never_offers_a_time_that_has_passed(): void
    {
        $context = $this->context();
        $this->makeSchedule($context['provider'], $context['offering'], 1);

        $past = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->subMinutes(30)->format('Y-m-d H:i:s'));
        $ahead = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(2)->format('Y-m-d').' 09:00:00');

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/offerings/'.$context['offering'].'/availability?'.http_build_query([
            'from' => now()->format('Y-m-d'),
            'to' => now()->addDays(10)->format('Y-m-d'),
        ]));

        $response->assertOk();

        $ids = array_column($response->json('slots'), 'id');

        $this->assertContains($ahead, $ids);
        $this->assertNotContains($past, $ids);
    }

    public function test_a_slot_in_the_past_is_refused_as_bad_input(): void
    {
        $context = $this->context();
        $this->makeSchedule($context['provider'], $context['offering'], 1);
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->subHour()->format('Y-m-d H:i:s'));

        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);

        $response = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'past-slot-'.Str::uuid()]);

        $response->assertStatus(422);
        $response->assertJsonPath('reason', 'slot_in_the_past');
        $this->assertSame(__('app.booking.refusals.slot_in_the_past'), $response->json('message'));
        $this->assertSame(0, DB::table('appointments')->count());
    }

    public function test_the_booking_door_says_in_arabic_that_the_number_is_not_verified(): void
    {
        $context = $this->context();
        $slot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, now()->addDays(3)->format('Y-m-d').' 09:00:00');

        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['phone_verified_at' => null]);
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);
        $this->authenticate($userId);

        $response = $this->postJson('/api/v1/appointments', [
            'slot_id' => $slot,
            'patient_id' => $context['patient'],
        ], ['Idempotency-Key' => 'unverified-'.Str::uuid()]);

        $response->assertStatus(403);
        $response->assertJsonPath('reason', 'phone_unverified');
        $response->assertJsonPath('phone_verified', false);
        $this->assertSame('لازم تأكد رقم الموبايل الأول قبل الحجز.', $response->json('message'));
    }

    public function test_signing_in_with_a_code_marks_the_number_verified(): void
    {
        $phone = '01001234567';

        // An account that exists and has not proved its number yet: the code is what
        // proves it, and it is not what creates the account.
        $this->makeRegisteredPatient('+201001234567', verified: false);

        $code = (string) $this->postJson('/api/v1/auth/patient/code', ['phone' => $phone])->assertOk()->json('demo_code');

        $this->postJson('/api/v1/auth/patient/verify', ['phone' => $phone, 'code' => $code])->assertOk();

        $this->assertNotNull(
            DB::table('users')->where('phone', '+201001234567')->value('phone_verified_at')
        );
    }

    public function test_a_number_a_code_already_proved_is_marked_verified(): void
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['phone' => '+201111111111', 'phone_verified_at' => null]);

        DB::table('patient_login_codes')->insert([
            'id' => (string) Str::uuid(),
            'phone' => '+201111111111',
            'purpose' => 'sign_in',
            'code_hash' => hash('sha256', 'irrelevant'),
            'attempts' => 0,
            'expires_at' => now()->subMinutes(5),
            'consumed_at' => now()->subMinutes(10),
            'created_at' => now()->subMinutes(15),
        ]);

        $other = $this->makeUser();
        DB::table('users')->where('id', $other)->update(['phone' => '+201222222222', 'phone_verified_at' => null]);

        $migration = require database_path('migrations/2026_12_19_000038_mark_numbers_a_code_proved.php');
        $migration->up();

        $this->assertNotNull(DB::table('users')->where('id', $userId)->value('phone_verified_at'));
        // A number with no consumed code stays unproved: the backfill reads proof, it
        // does not hand it out.
        $this->assertNull(DB::table('users')->where('id', $other)->value('phone_verified_at'));
    }

    public function test_the_patient_can_put_a_picture_on_the_account(): void
    {
        $userId = $this->makeUser();
        $patientId = $this->makePatient($userId);
        $this->authenticate($userId);

        $response = $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('me.jpg', 600, 600),
        ], ['Accept' => 'application/json']);

        $response->assertOk();

        $url = (string) $response->json('photo_url');

        // The picture lives in the row, not on a disk the host may not serve.
        $this->assertNotNull(DB::table('patient_photos')->where('patient_id', $patientId)->first());
        $this->assertStringContainsString('/api/v1/patients/'.$patientId.'/photo', $url);

        // The profile call mints its own token, so its link can never be equal to the
        // upload's as a string. The address and the version are what the fix is about:
        // the same stored picture, addressed again now, and never a token written down.
        $profileUrl = (string) $this->getJson('/api/v1/patient/profile')
            ->assertOk()
            ->json('patient.photo_url');

        $this->assertSame($this->pictureAddress($url), $this->pictureAddress($profileUrl));
    }

    public function test_the_url_the_upload_returns_actually_serves_the_picture(): void
    {
        $userId = $this->makeUser();
        $patientId = $this->makePatient($userId);
        $this->authenticate($userId);

        $url = (string) $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('face.png', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk()->json('photo_url');

        // No token: this is the request an image widget makes. It must answer with the
        // picture, or the screen that uploaded it shows nothing.
        $this->app['auth']->forgetGuards();

        $served = $this->get($url);

        $served->assertOk();
        $served->assertHeader('Content-Type', function_exists('imagewebp') ? 'image/webp' : 'image/png');
        $this->assertGreaterThan(100, strlen((string) $served->getContent()));

        // A replaced picture answers at a new URL, so the app's cache cannot serve the
        // old face.
        $this->authenticate($userId);

        $second = (string) $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('face2.jpg', 300, 300),
        ], ['Accept' => 'application/json'])->assertOk()->json('photo_url');

        $this->assertNotSame($url, $second);
        $this->get($second)->assertOk();
        $this->assertSame(1, DB::table('patient_photos')->where('patient_id', $patientId)->count());
    }

    /**
     * The address of a picture must be drawn when it is handed out, never stored.
     *
     * It used to be minted once, at upload, and written into the patient row: ten
     * minutes later the token inside it had expired, and every read from then on
     * answered with a link this very server refused with a 403 - a photo that
     * uploaded every time and never appeared.
     */
    public function test_a_picture_still_loads_after_the_link_window_has_passed(): void
    {
        $userId = $this->makeUser();
        $this->makePatient($userId);
        $this->authenticate($userId);

        $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('face.png', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk();

        // Past the window the upload's own link lived for.
        $this->travel(PatientPhoto::LINK_MINUTES + 1)->minutes();

        $url = (string) $this->getJson('/api/v1/patient/profile')
            ->assertOk()
            ->json('patient.photo_url');

        $this->assertNotSame('', $url);

        // No token from this client: this is the request an image widget makes.
        $this->app['auth']->forgetGuards();

        $this->get($url)->assertOk()->assertHeader('Content-Type', function_exists('imagewebp') ? 'image/webp' : 'image/png');
    }

    public function test_the_app_photo_route_uploads_and_clears_the_picture(): void
    {
        $userId = $this->makeUser();
        $this->makePatient($userId);
        $this->authenticate($userId);

        $uploaded = $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('face.png', 400, 400),
        ], ['Accept' => 'application/json'])->assertOk();

        // The app's contract: one field in, `{photo_url}` out.
        $url = (string) $uploaded->json('photo_url');

        $this->assertNotSame('', $url);

        // Signing in answers with the picture field too, so a fresh account reads null
        // rather than having to guess whether the field exists.
        $this->makeRegisteredPatient('+201001234567');

        $code = (string) $this->postJson('/api/v1/auth/patient/code', ['phone' => '01001234567'])->json('demo_code');
        $this->postJson('/api/v1/auth/patient/verify', ['phone' => '01001234567', 'code' => $code])
            ->assertOk()
            ->assertJsonPath('patient.photo_url', null);

        $cleared = $this->deleteJson('/api/v1/auth/patient/photo', [], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('photo_url', null);

        $this->assertNull($cleared->json('photo_url'));
        $this->assertNull(DB::table('patients')->where('user_id', $userId)->value('photo_url'));

        // The bytes go with it: a cleared picture is not still answerable at its old URL.
        $this->get($url)->assertNotFound();
    }

    public function test_a_photo_left_on_the_old_disk_is_never_handed_back_as_a_dead_url(): void
    {
        Storage::fake('public');

        $userId = $this->makeUser();
        $patientId = $this->makePatient($userId);

        // The shape an older upload left behind: a path on a disk that does not survive
        // a deploy. The file is not there any more.
        DB::table('patients')->where('id', $patientId)->update(['photo_url' => 'patient-photos/old.jpg']);

        $this->authenticate($userId);

        // No file and no row: no URL at all, so the app draws its own placeholder
        // instead of an image that fails to load.
        $this->getJson('/api/v1/patient/profile')->assertOk()->assertJsonPath('patient.photo_url', null);

        // With a picture saved since the change, the row answers even though the old
        // column still names the disk.
        $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->image('me.jpg', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $url = (string) $this->getJson('/api/v1/patient/profile')->json('patient.photo_url');

        $this->assertStringContainsString('/api/v1/patients/'.$patientId.'/photo', $url);
        $this->get($url)->assertOk();
    }

    public function test_a_file_that_is_not_a_picture_is_refused(): void
    {
        $userId = $this->makeUser();
        $this->makePatient($userId);
        $this->authenticate($userId);

        $this->post('/api/v1/auth/patient/photo', [
            'photo' => UploadedFile::fake()->create('cv.pdf', 40, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    /**
     * @return array{provider: string, branch: string, service: string, doctor: string, offering: string, patient: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'service' => $service,
            'doctor' => $doctor,
            'offering' => $offering,
            'patient' => $this->makePatient(),
        ];
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('patient-server-fixes')->plainTextToken);
    }

    /**
     * A picture link without its token: the address, and the version it points at.
     *
     * Every read mints its own token, so two links to the same picture are never equal
     * as strings. What has to hold is that they name the same picture.
     */
    private function pictureAddress(string $url): string
    {
        $parts = parse_url($url);
        parse_str((string) ($parts['query'] ?? ''), $query);
        unset($query['token']);

        return (string) ($parts['path'] ?? '').'?'.http_build_query($query);
    }
}
