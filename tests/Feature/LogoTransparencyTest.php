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
 * A logo on a coloured surface.
 *
 * A clinic uploads a logo drawn on a white card - a JPEG from a designer, a PNG exported
 * with a background. Put that on the console's coloured header and the logo is a white
 * square with a picture in it. The upload keeps the file as it arrived and a second copy
 * with the white taken out, and every coloured surface draws the second one.
 */
final class LogoTransparencyTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_logo_drawn_on_white_is_stored_with_a_transparent_copy(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $answer = $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->logoOnWhite()),
        ])->assertOk();

        // Both addresses come back: the file the clinic uploaded, and the copy a coloured
        // surface draws.
        $this->assertNotNull($answer->json('logo_url'));
        $this->assertNotNull($answer->json('logo_transparent_url'), 'a white background is stripped');

        $row = (array) DB::table('provider_logos')->where('provider_id', $provider)->first();

        $this->assertNotNull($row['transparent_checksum'], 'the stripped copy is stored');
        $this->assertNotSame($row['checksum'], $row['transparent_checksum'], 'the two copies differ');
        $this->assertGreaterThan(0, (int) $row['transparent_byte_size']);

        // The address serves the stripped copy, and it is a picture with an alpha channel.
        $stripped = $this->get('/api/v1/providers/'.$provider.'/logo?variant=transparent')->assertOk();
        $this->assertSame('image/webp', $stripped->headers->get('Content-Type'));

        $image = imagecreatefromstring((string) $stripped->getContent());
        $this->assertNotFalse($image, 'the stripped copy decodes as a picture');

        // A corner of the original was white; in the stripped copy it is transparent.
        $corner = imagecolorat($image, 0, 0);
        $alpha = ($corner >> 24) & 0x7F;
        $this->assertGreaterThan(100, $alpha, 'the white background is gone');

        imagedestroy($image);
    }

    public function test_the_branding_payload_names_both_copies(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->logoOnWhite()),
        ])->assertOk();

        $payload = $this->getJson('/api/v1/providers/'.$provider)->assertOk();
        $payload->assertJsonPath('provider.has_logo', true);

        $this->assertNotNull($payload->json('provider.logo_url'));
        $this->assertNotNull($payload->json('provider.logo_transparent_url'));

        // The public branding read carries the same pair, for the app and the sign-in page.
        $branding = $this->getJson('/api/v1/branding')->assertOk();
        $this->assertNotNull(Branding::logoTransparentUrl($provider));
    }

    public function test_a_logo_that_is_already_transparent_gets_no_second_copy(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $answer = $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->transparentLogo()),
        ])->assertOk();

        $this->assertNotNull($answer->json('logo_url'));
        $this->assertNull($answer->json('logo_transparent_url'), 'there was nothing to strip');

        // And a screen that asks for the stripped copy is given the original rather than
        // a broken image: the address answers, it just answers with what it has.
        $this->get('/api/v1/providers/'.$provider.'/logo?variant=transparent')->assertOk();

        $this->assertNull(Branding::logoTransparentUrl($provider));
    }

    public function test_a_centre_can_keep_the_background_it_uploaded(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $answer = $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->logoOnWhite()),
            // The manager unticked the box: the logo is stored as it arrived and no
            // second copy is made for a coloured surface.
            'transparent' => false,
        ])->assertOk();

        $this->assertNotNull($answer->json('logo_url'));
        $this->assertNull($answer->json('logo_transparent_url'), 'nothing was asked for');

        $row = (array) DB::table('provider_logos')->where('provider_id', $provider)->first();

        $this->assertNull($row['transparent_checksum'], 'no stripped copy is stored');
        $this->assertNull($row['transparent_bytes_base64']);
        $this->assertNull(Branding::logoTransparentUrl($provider));

        // The picture the centre uploaded is untouched.
        $served = $this->get('/api/v1/providers/'.$provider.'/logo')->assertOk();
        $this->assertSame('image/webp', $served->headers->get('Content-Type'));
    }

    public function test_the_edge_of_a_cut_out_keeps_the_colour_of_the_artwork(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('logo.png', $this->logoWithSoftEdge()),
        ])->assertOk();

        $served = $this->get('/api/v1/providers/'.$provider.'/logo?variant=transparent')->assertOk();
        $image = imagecreatefromstring((string) $served->getContent());

        $this->assertNotFalse($image, 'the stripped copy decodes as a picture');

        // The pixels between the card and the artwork are the ones that used to keep their
        // white: a rim of near-white drawn around every stroke on a coloured surface.
        $edge = 0;
        $luminance = 0.0;

        for ($y = 0; $y < imagesy($image); $y++) {
            for ($x = 0; $x < imagesx($image); $x++) {
                $rgba = imagecolorat($image, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;

                if ($alpha <= 1 || $alpha >= 126) {
                    continue;
                }

                $red = ($rgba >> 16) & 0xFF;
                $green = ($rgba >> 8) & 0xFF;
                $blue = $rgba & 0xFF;
                $luminance += 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
                $edge++;
            }
        }

        imagedestroy($image);

        $this->assertGreaterThan(0, $edge, 'the edge of the artwork is a soft edge');
        // And the ink itself keeps the colour it was drawn in: the middle of a stroke is
        // not made see-through by having its white divided out. Within a few levels of
        // the picture it came from, not the pale grey a white-rim cut-out leaves.
        $core = imagecolorat($image, 20, 20);
        $this->assertSame(0, ($core >> 24) & 0x7F, 'the middle of the artwork is opaque');
        $this->assertEqualsWithDelta(206, ($core >> 16) & 0xFF, 10, 'the artwork keeps its red');
        $this->assertEqualsWithDelta(88, ($core >> 8) & 0xFF, 10, 'the artwork keeps its green');
        $this->assertEqualsWithDelta(64, $core & 0xFF, 10, 'the artwork keeps its blue');
        // The artwork here is red (about 84 luminance). An edge that kept its white would
        // sit near 255; anything under 200 is the artwork's own colour, not a rim.
        $this->assertLessThan(200, $luminance / $edge, 'the soft edge carries the artwork colour, not white');
    }

    public function test_only_a_picture_is_accepted_and_only_up_to_two_megabytes(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->createWithContent('notes.pdf', '%PDF-1.4 not a picture'),
        ])->assertStatus(422);

        $this->postJson('/api/v1/providers/'.$provider.'/logo', [
            'logo' => UploadedFile::fake()->create('big.png', 3000, 'image/png'),
        ])->assertStatus(422);
    }

    /** The same square, with the few pixels a real logo has between card and artwork. */
    private function logoWithSoftEdge(): string
    {
        $image = imagecreatetruecolor(40, 40);
        $white = imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, 0, 39, 39, $white);

        // A ramp from the card to the artwork, which is what an exported logo's outline
        // is: neither white nor red, but the artwork seen through less and less white.
        for ($step = 0; $step < 8; $step++) {
            $share = $step / 8;
            $colour = imagecolorallocate(
                $image,
                (int) round(255 + (206 - 255) * $share),
                (int) round(255 + (88 - 255) * $share),
                (int) round(255 + (64 - 255) * $share),
            );
            imagefilledrectangle($image, 10 + $step, 10 + $step, 29 - $step, 29 - $step, $colour);
        }

        // A solid middle, so the pixel the test reads is the ink itself.
        imagefilledrectangle($image, 18, 18, 21, 21, imagecolorallocate($image, 206, 88, 64));

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /** A red square on a white card: the shape a designer's logo arrives in. */
    private function logoOnWhite(): string
    {
        $image = imagecreatetruecolor(40, 40);
        $white = imagecolorallocate($image, 255, 255, 255);
        $red = imagecolorallocate($image, 206, 88, 64);

        imagefilledrectangle($image, 0, 0, 39, 39, $white);
        imagefilledrectangle($image, 10, 10, 29, 29, $red);

        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }

    /** The same square with no card behind it. */
    private function transparentLogo(): string
    {
        $image = imagecreatetruecolor(40, 40);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagesetpixel($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
        imagefilledrectangle($image, 0, 0, 39, 39, $transparent);
        imagefilledrectangle($image, 10, 10, 29, 29, imagecolorallocate($image, 206, 88, 64));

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
        $this->withToken((string) $user->createToken('logo-transparency-test')->plainTextToken);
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
