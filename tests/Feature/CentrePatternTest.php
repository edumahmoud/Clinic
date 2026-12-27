<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\Branding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A centre's texture behind its own colour.
 *
 * The header and the rail carry the centre's colour. A centre that wants more than a flat
 * fill uploads one picture, and those two surfaces repeat it over that colour: one
 * upload, one address, and removing it puts the flat colour back.
 */
final class CentrePatternTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_supervisor_uploads_a_pattern_and_every_surface_reads_it(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $answer = $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('pattern.png', $this->tiles()),
        ])->assertOk();

        $this->assertSame('/api/v1/providers/'.$provider.'/pattern', $answer->json('pattern_url'));

        $row = (array) DB::table('provider_patterns')->where('provider_id', $provider)->first();
        $this->assertSame('image/webp', $row['mime_type'], 'one format on the way in');
        $this->assertGreaterThan(0, (int) $row['byte_size']);

        // The address serves the picture, and the address carries the bytes' checksum so a
        // replaced texture is a changed address.
        $this->get('/api/v1/providers/'.$provider.'/pattern')->assertOk()->assertHeader('Content-Type', 'image/webp');

        $url = Branding::patternUrl($provider);
        $this->assertNotNull($url);
        $this->assertStringContainsString(substr((string) $row['checksum'], 0, 12), (string) $url);

        // Both reads that feed a screen carry the same address.
        $this->getJson('/api/v1/providers/'.$provider)->assertOk()->assertJsonPath('provider.pattern_url', $url);
        // Named explicitly, because a database with more than one centre answers the
        // first of them when nobody names one.
        $this->getJson('/api/v1/branding?provider='.$provider)->assertOk()->assertJsonPath('pattern_url', $url);
    }

    public function test_uploading_again_replaces_the_texture(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('one.png', $this->tiles()),
        ])->assertOk();

        $first = (string) DB::table('provider_patterns')->where('provider_id', $provider)->value('checksum');

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('two.png', $this->stripes()),
        ])->assertOk();

        $rows = DB::table('provider_patterns')->where('provider_id', $provider)->get();
        $this->assertCount(1, $rows, 'one row per centre');
        $this->assertNotSame($first, (string) $rows->first()->checksum);
    }

    public function test_removing_the_pattern_puts_the_flat_colour_back(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('pattern.png', $this->tiles()),
        ])->assertOk();

        $this->deleteJson('/api/v1/providers/'.$provider.'/pattern')->assertOk()->assertJsonPath('pattern_url', null);

        $this->assertNull(Branding::patternUrl($provider));
        $this->get('/api/v1/providers/'.$provider.'/pattern')->assertNotFound();
    }

    public function test_a_member_who_is_not_a_supervisor_cannot_change_the_pattern(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->makeUser());

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('pattern.png', $this->tiles()),
        ])->assertStatus(403);

        $this->assertSame(0, DB::table('provider_patterns')->count());
    }

    public function test_only_a_picture_is_accepted_and_only_up_to_two_megabytes(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->createWithContent('notes.pdf', '%PDF-1.4 not a picture'),
        ])->assertStatus(422);

        $this->postJson('/api/v1/providers/'.$provider.'/pattern', [
            'pattern' => UploadedFile::fake()->create('big.png', 3000, 'image/png'),
        ])->assertStatus(422);
    }

    /** A tile: the shape a pattern arrives in, small enough to repeat. */
    private function tiles(): string
    {
        $image = imagecreatetruecolor(24, 24);
        $paper = imagecolorallocate($image, 247, 244, 241);
        $brand = imagecolorallocate($image, 206, 88, 64);

        imagefilledrectangle($image, 0, 0, 23, 23, $paper);
        imagefilledrectangle($image, 0, 0, 11, 11, $brand);
        imagefilledrectangle($image, 12, 12, 23, 23, $brand);

        return $this->png($image);
    }

    private function stripes(): string
    {
        $image = imagecreatetruecolor(24, 24);
        $paper = imagecolorallocate($image, 247, 244, 241);
        $brand = imagecolorallocate($image, 206, 88, 64);

        imagefilledrectangle($image, 0, 0, 23, 23, $paper);
        imagefilledrectangle($image, 0, 0, 23, 5, $brand);

        return $this->png($image);
    }

    private function png(\GdImage $image): string
    {
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('centre-pattern-test')->plainTextToken);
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
}
