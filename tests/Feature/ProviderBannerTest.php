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
 * The pictures on the patient's home screen.
 *
 * What is checked: the manager writes a banner and its picture, the patient reads it with
 * an address that serves the bytes; the centre's switch hides every banner at once; a
 * banner switched off, or outside its window, is not sent; and a member who is not the
 * centre's manager cannot write any of it.
 */
final class ProviderBannerTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_banner_reaches_the_patients_home_screen(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $doctorUser = $this->makeUser();
        $this->makeMembership($provider, $doctorUser);
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeAffiliation($provider, $doctor);

        $this->authenticate($supervisor);

        $created = $this->postJson("/api/v1/providers/{$provider}/banners", [
            'title' => 'عرض الشهر',
            'target_type' => 'doctor',
            'target_id' => $doctor,
            'sort_order' => 2,
        ])->assertCreated();

        $banner = (string) $created->json('id');
        $this->assertSame('doctor', $created->json('target.type'));

        $this->post("/api/v1/providers/{$provider}/banners/{$banner}/image", [
            'photo' => UploadedFile::fake()->image('banner.png', 1200, 450),
        ])->assertOk();

        // The patient's own read: the carousel is drawn from this answer alone.
        $this->authenticate($this->makeUser());

        $answer = $this->getJson("/api/v1/marketplace/providers/{$provider}/banners")->assertOk();

        $this->assertTrue($answer->json('enabled'));
        $this->assertCount(1, $answer->json('banners'));
        $this->assertSame('عرض الشهر', $answer->json('banners.0.title'));
        $this->assertSame('doctor', $answer->json('banners.0.target.type'));
        $this->assertSame($doctor, $answer->json('banners.0.target.id'));

        $url = (string) $answer->json('banners.0.image_url');
        $this->assertNotSame('', $url);
        $this->get($url)->assertOk();
    }

    public function test_the_centres_switch_hides_every_banner_at_once(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $banner = $this->banner($provider);

        $this->authenticate($supervisor);

        $this->patchJson("/api/v1/providers/{$provider}/banner-settings", ['enabled' => false])->assertOk();

        // The banner itself still says it is on: the switch is the centre's, not its own.
        $this->assertTrue((bool) DB::table('provider_banners')->where('id', $banner)->value('is_active'));

        $this->authenticate($this->makeUser());

        $answer = $this->getJson("/api/v1/marketplace/providers/{$provider}/banners")->assertOk();

        $this->assertFalse($answer->json('enabled'));
        $this->assertSame([], $answer->json('banners'));
    }

    public function test_a_switched_off_or_expired_banner_is_not_sent_and_the_list_is_ordered(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);

        $this->banner($provider, 'الثاني', 2);
        $this->banner($provider, 'الأول', 1);
        $this->banner($provider, 'موقوف', 3, ['is_active' => false]);
        $this->banner($provider, 'منتهي', 4, [
            'starts_at' => '2026-12-01 00:00:00',
            'ends_at' => '2026-12-02 00:00:00',
        ]);

        $this->authenticate($supervisor);
        $admin = $this->getJson("/api/v1/providers/{$provider}/banners")->assertOk();
        $this->assertCount(4, $admin->json('banners'));

        $this->authenticate($this->makeUser());
        $answer = $this->getJson("/api/v1/marketplace/providers/{$provider}/banners")->assertOk();

        $this->assertSame(['الأول', 'الثاني'], array_column($answer->json('banners'), 'title'));
    }

    public function test_a_member_who_is_not_the_manager_cannot_write_a_banner(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($provider, $member);

        $this->authenticate($member);

        $this->postJson("/api/v1/providers/{$provider}/banners", ['title' => 'لا'])->assertStatus(403);
        $this->patchJson("/api/v1/providers/{$provider}/banner-settings", ['enabled' => false])->assertStatus(403);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function banner(string $providerId, string $title = 'بانر', int $order = 0, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        $now = now();

        DB::table('provider_banners')->insert(array_merge([
            'id' => $id,
            'provider_id' => $providerId,
            'title' => $title,
            'image_bytes_base64' => base64_encode('picture-bytes'),
            'image_mime' => 'image/webp',
            'image_bytes' => 13,
            'image_checksum' => hash('sha256', $title),
            'target_type' => 'none',
            'target_id' => null,
            'sort_order' => $order,
            'is_active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $overrides));

        return $id;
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
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('banner-test')->plainTextToken);
    }
}
