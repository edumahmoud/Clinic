<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\AccountSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor's face, from the account screen to the patient choosing them.
 *
 * The picture lives in one row on the account. What a patient reads is the profile's
 * `photo_url`, and the route it points at answers without a session, because the
 * marketplace draws a doctor before anybody signs in.
 */
final class DoctorPhotoTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctors_picture_reaches_the_profile_the_patient_reads(): void
    {
        $user = $this->doctor();
        $profile = $this->makeDoctorProfile($user);
        $this->actingAs(User::query()->findOrFail($user));

        Livewire::test(AccountSettings::class)
            ->set('photo', UploadedFile::fake()->createWithContent('face.png', $this->png()))
            ->call('savePhoto');

        $url = DB::table('doctor_profiles')->where('id', $profile)->value('photo_url');

        $this->assertNotNull($url);
        $this->assertStringContainsString('/api/v1/doctors/'.$profile.'/photo', (string) $url);

        // Nobody is signed in here: the patient choosing a doctor is not the doctor.
        auth()->logout();

        $this->get(route('doctors.photo.show', ['doctor' => $profile]))->assertOk();
    }

    public function test_removing_the_picture_clears_the_profile_and_the_route(): void
    {
        $user = $this->doctor();
        $profile = $this->makeDoctorProfile($user);
        $this->actingAs(User::query()->findOrFail($user));

        Livewire::test(AccountSettings::class)
            ->set('photo', UploadedFile::fake()->createWithContent('face.png', $this->png()))
            ->call('savePhoto');

        Livewire::test(AccountSettings::class)->call('removePhoto');

        $this->assertNull(DB::table('doctor_profiles')->where('id', $profile)->value('photo_url'));
        $this->get(route('doctors.photo.show', ['doctor' => $profile]))->assertNotFound();
    }

    public function test_a_member_who_is_not_a_doctor_keeps_their_picture_to_themselves(): void
    {
        $id = $this->makeUser();
        DB::table('users')->where('id', $id)->update(['password' => Hash::make('ClinicFlow2026!')]);
        $this->actingAs(User::query()->findOrFail($id));

        Livewire::test(AccountSettings::class)
            ->set('photo', UploadedFile::fake()->createWithContent('face.png', $this->png()))
            ->call('savePhoto');

        $this->assertSame(1, DB::table('user_avatars')->where('user_id', $id)->count());
        $this->assertSame(0, DB::table('doctor_profiles')->where('user_id', $id)->count());
    }

    public function test_the_marketplace_carries_the_centres_logo(): void
    {
        $provider = $this->makeProvider();
        $this->makeBranch($provider);

        $bytes = 'a picture the test never decodes';
        DB::table('provider_logos')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'mime_type' => 'image/png',
            'byte_size' => strlen($bytes),
            'bytes_base64' => base64_encode($bytes),
            'checksum' => hash('sha256', $bytes),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($this->makeUser()), 'sanctum');

        $response = $this->getJson('/api/v1/marketplace/providers')->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', $provider);

        $this->assertNotNull($row);
        $this->assertStringContainsString('/api/v1/providers/'.$provider.'/logo', (string) $row['logo_url']);
    }

    /** A signed-in doctor: a person with a password and a doctor's profile. */
    private function doctor(): string
    {
        $id = $this->makeUser();

        DB::table('users')->where('id', $id)->update(['password' => Hash::make('ClinicFlow2026!')]);

        return $id;
    }

    /** A one-pixel picture, small enough to travel in a test and real enough to decode. */
    private function png(): string
    {
        return (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/wD/AL0AAAAASUVORK5CYII=',
            true
        );
    }
}
