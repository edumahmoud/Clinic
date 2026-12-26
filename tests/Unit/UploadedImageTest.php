<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Media\UploadedImage;
use PHPUnit\Framework\TestCase;

/**
 * What a picture becomes when it is stored.
 *
 * One format on the way in, and never a refused upload: a picture the server cannot
 * convert is kept exactly as it arrived, with the reason recorded.
 */
final class UploadedImageTest extends TestCase
{
    public function test_a_png_becomes_webp_and_keeps_its_transparency(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('this PHP has no WebP encoder');
        }

        $png = $this->png(alpha: true);

        $result = UploadedImage::webp($png, 'image/png');

        $this->assertTrue($result['converted']);
        $this->assertSame('image/webp', $result['mime_type']);
        $this->assertStringStartsWith('RIFF', $result['bytes']);
        $this->assertSame('WEBP', substr($result['bytes'], 8, 4));

        // The alpha channel is still there: the corner the source left fully transparent
        // (127 in GD's seven-bit alpha) is still fully transparent, not flattened onto
        // white - a logo stored on white is a broken logo.
        $decoded = imagecreatefromstring($result['bytes']);
        $this->assertNotFalse($decoded);
        $this->assertSame(127, imagecolorat($decoded, 0, 0) >> 24);
    }

    public function test_a_jpeg_becomes_webp(): void
    {
        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('this PHP has no WebP encoder');
        }

        $image = imagecreatetruecolor(24, 24);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 40));
        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();
        imagedestroy($image);

        $result = UploadedImage::webp($jpeg, 'image/jpeg');

        $this->assertTrue($result['converted']);
        $this->assertSame('image/webp', $result['mime_type']);
    }

    public function test_webp_already_webp_is_left_alone(): void
    {
        $result = UploadedImage::webp('RIFF0000WEBP', 'image/webp');

        $this->assertFalse($result['converted']);
        $this->assertSame('image/webp', $result['mime_type']);
    }

    public function test_a_document_is_not_an_image_and_is_kept_as_it_arrived(): void
    {
        $result = UploadedImage::webp('%PDF-1.7', 'application/pdf');

        $this->assertFalse($result['converted']);
        $this->assertSame('application/pdf', $result['mime_type']);
        $this->assertSame('%PDF-1.7', $result['bytes']);
        $this->assertSame('not_an_image', $result['reason']);
    }

    public function test_a_heic_with_no_decoder_is_kept_and_says_why(): void
    {
        if (class_exists(\Imagick::class)) {
            $this->markTestSkipped('this PHP can read HEIC');
        }

        $result = UploadedImage::webp('heic-bytes', 'image/heic');

        $this->assertFalse($result['converted']);
        $this->assertSame('heic-bytes', $result['bytes']);
        $this->assertSame('heic_unsupported', $result['reason']);
    }

    private function png(bool $alpha): string
    {
        $image = imagecreatetruecolor(16, 16);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int) imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagefilledrectangle($image, 4, 4, 12, 12, (int) imagecolorallocate($image, 10, 120, 200));
        ob_start();
        imagepng($image);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
