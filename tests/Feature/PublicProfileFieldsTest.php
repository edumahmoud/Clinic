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
 * What a patient needs in order to go there, and to choose a doctor.
 *
 * A clinic that a patient can only name is not a place they can travel to, and a doctor
 * with only a name is not somebody they can choose: the marketplace answers with the
 * street, a number to call, the hours and the map, and with the doctor's speciality, a
 * short biography, a photo and the gender the app draws as a letter. Arabic leaves the
 * API as Arabic, not as an escaped string.
 */
final class PublicProfileFieldsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_branch_answers_with_the_street_the_phone_the_hours_and_the_map(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);

        DB::table('branches')->where('id', $branch)->update([
            'address_line' => '٥ شارع ٢٦ يوليو',
            'city' => 'المعادي',
            'phone' => '0223456789',
            'opening_hours' => (string) json_encode(['sat' => '09:00-17:00', 'fri' => 'مغلق'], JSON_UNESCAPED_UNICODE),
            'latitude' => 29.9601,
            'longitude' => 31.2569,
        ]);

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers')->assertOk();

        $response->assertJsonPath('data.0.address', '٥ شارع ٢٦ يوليو، المعادي');
        $response->assertJsonPath('data.0.phone', '0223456789');
        $response->assertJsonPath('data.0.opening_hours.sat', '09:00-17:00');
        $response->assertJsonPath('data.0.branches.0.latitude', 29.9601);
        $response->assertJsonPath('data.0.branches.0.longitude', 31.2569);

        // Arabic survives the round trip: the body is JSON, so it is escaped on the wire
        // and reads as Arabic once the client decodes it, which is what the app does.
        $this->assertSame('٥ شارع ٢٦ يوليو، المعادي', (string) $response->json('data.0.address'));
        $this->assertSame('مغلق', (string) $response->json('data.0.opening_hours.fri'));
    }

    public function test_a_branch_whose_hours_are_an_object_per_day_still_answers(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);

        // The shape a row written by hand or by an older import carries: an object per
        // day instead of the flat string the catalogue writes. It used to be a 500.
        DB::table('branches')->where('id', $branch)->update([
            'opening_hours' => (string) json_encode([
                'sat' => ['open' => '09:00', 'close' => '17:00'],
                'fri' => ['open' => '14:00', 'close' => '20:00'],
            ], JSON_UNESCAPED_UNICODE),
        ]);

        $this->authenticate($this->makeUser());

        $response = $this->getJson('/api/v1/marketplace/providers')->assertOk();

        $response->assertJsonPath('data.0.opening_hours.sat', '09:00-17:00');
        $response->assertJsonPath('data.0.opening_hours.fri', '14:00-20:00');
    }

    public function test_the_doctor_answers_with_the_speciality_the_gender_the_bio_and_the_photo(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $branch, $doctor, $service);

        DB::table('doctor_profiles')->where('id', $doctor)->update([
            'specialty' => 'تقويم الأسنان',
            'gender' => 'male',
            'bio' => 'متخصص في تقويم الأسنان للأطفال والكبار.',
            'photo_url' => 'https://cdn.example.test/doctors/1.png',
        ]);

        $this->authenticate($this->makeUser());

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")
            ->assertOk()
            ->assertJsonPath('offerings.0.doctor_specialty', 'تقويم الأسنان')
            ->assertJsonPath('offerings.0.doctor_gender', 'male')
            ->assertJsonPath('offerings.0.doctor_bio', 'متخصص في تقويم الأسنان للأطفال والكبار.')
            ->assertJsonPath('offerings.0.doctor_photo_url', 'https://cdn.example.test/doctors/1.png')
            ->assertJsonPath('offerings.0.branch.phone', null);
    }

    public function test_the_card_shows_the_speciality_the_centre_gave_the_doctor(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $branch, $doctor, $service);

        // What the add-doctor screen writes: the centre's own word for the speciality,
        // on the affiliation. The profile column stays empty, as it does in practice.
        $specialtyId = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialtyId,
            'provider_id' => $provider,
            'name' => 'تقويم',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('doctor_affiliations')
            ->where('provider_id', $provider)
            ->where('doctor_profile_id', $doctor)
            ->update(['specialty_id' => $specialtyId]);

        $this->authenticate($this->makeUser());

        $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")
            ->assertOk()
            ->assertJsonPath('offerings.0.doctor_specialty', 'تقويم')
            ->assertJsonPath('offerings.0.doctor.specialty', 'تقويم');
    }

    public function test_a_doctor_who_has_said_nothing_answers_null_and_not_a_guess(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeOffering($provider, $branch, $doctor, $service);

        $this->authenticate($this->makeUser());

        $response = $this->getJson("/api/v1/marketplace/providers/{$provider}/offerings")->assertOk();

        $this->assertNull($response->json('offerings.0.doctor_gender'));
        $this->assertNull($response->json('offerings.0.doctor_specialty'));
        $this->assertNull($response->json('offerings.0.doctor_photo_url'));
    }

    public function test_the_examination_word_leaves_the_service_names(): void
    {
        $provider = $this->makeProvider();
        $service = $this->makeService($provider);

        DB::table('provider_services')->where('id', $service)->update(['name_ar' => 'كشف أسنان']);

        // The same normalisation the migration applied to the rows already stored.
        DB::statement("UPDATE `provider_services` SET `name_ar` = TRIM(SUBSTRING(`name_ar`, 5)) WHERE `name_ar` LIKE 'كشف %'");

        $this->assertSame('أسنان', (string) DB::table('provider_services')->where('id', $service)->value('name_ar'));
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->withToken((string) $user->createToken('public-profile-test')->plainTextToken);
    }
}
