<?php

declare(strict_types=1);

namespace App\Media;

/**
 * What a picture becomes when it is stored.
 *
 * One format on the way in, so every path that keeps a picture - a patient's face, a
 * doctor's, a service's, a centre's logo, an attachment on a visit - stores the same
 * thing: WebP. It keeps transparency, it is smaller than the PNG or JPEG it came from,
 * and the browser decodes it without asking what the phone happened to send.
 *
 * The conversion never refuses an upload. If the server has no WebP encoder, or the file
 * is a HEIC that the available decoder cannot read, the bytes are stored exactly as they
 * arrived and the reason is recorded - a picture the clinic cannot convert is still a
 * picture it needs, and an upload that fails silently is worse than one that is bigger.
 */
final class UploadedImage
{
    /** The quality the encoder writes at: visually lossless on a face, half the bytes. */
    private const QUALITY = 82;

    /** What the encoder can read on its own. */
    private const READABLE = ['image/png', 'image/jpeg', 'image/jpg'];

    /** What only an Imagick build can read. */
    private const HEIC = ['image/heic', 'image/heif', 'image/heic-sequence', 'image/heif-sequence'];

    /**
     * @return array{bytes: string, mime_type: string, converted: bool, reason: string|null}
     */
    public static function webp(string $bytes, string $mimeType): array
    {
        $mime = strtolower(trim($mimeType));

        // Already WebP: nothing to do, and re-encoding would only lose quality.
        if ($mime === 'image/webp') {
            return ['bytes' => $bytes, 'mime_type' => 'image/webp', 'converted' => false, 'reason' => null];
        }

        if (! in_array($mime, self::READABLE, true) && ! in_array($mime, self::HEIC, true)) {
            return ['bytes' => $bytes, 'mime_type' => $mimeType, 'converted' => false, 'reason' => 'not_an_image'];
        }

        if (in_array($mime, self::HEIC, true)) {
            return self::fromHeic($bytes);
        }

        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return ['bytes' => $bytes, 'mime_type' => $mimeType, 'converted' => false, 'reason' => 'no_webp_encoder'];
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return ['bytes' => $bytes, 'mime_type' => $mimeType, 'converted' => false, 'reason' => 'unreadable'];
        }

        // A PNG's transparency survives: the palette is expanded to true colour and the
        // alpha channel is written as alpha, never flattened onto white - a logo with a
        // transparent background stored on white is a broken logo.
        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $encoded = self::encode($image);
        imagedestroy($image);

        if ($encoded === null) {
            return ['bytes' => $bytes, 'mime_type' => $mimeType, 'converted' => false, 'reason' => 'encode_failed'];
        }

        return ['bytes' => $encoded, 'mime_type' => 'image/webp', 'converted' => true, 'reason' => null];
    }

    /**
     * @return array{bytes: string, mime_type: string, converted: bool, reason: string|null}
     */
    private static function fromHeic(string $bytes): array
    {
        if (! class_exists(\Imagick::class)) {
            // An iPhone's own format, and nothing here that can read it. The file is kept
            // as it arrived rather than refused, and the reason says why it is not WebP.
            return ['bytes' => $bytes, 'mime_type' => 'image/heic', 'converted' => false, 'reason' => 'heic_unsupported'];
        }

        try {
            $image = new \Imagick();
            $image->readImageBlob($bytes);
            $image->setImageFormat('webp');
            $image->setImageCompressionQuality(self::QUALITY);
            $encoded = $image->getImageBlob();
            $image->clear();
        } catch (\Throwable) {
            return ['bytes' => $bytes, 'mime_type' => 'image/heic', 'converted' => false, 'reason' => 'heic_unreadable'];
        }

        if (! is_string($encoded) || $encoded === '') {
            return ['bytes' => $bytes, 'mime_type' => 'image/heic', 'converted' => false, 'reason' => 'heic_unreadable'];
        }

        return ['bytes' => $encoded, 'mime_type' => 'image/webp', 'converted' => true, 'reason' => null];
    }

    /**
     * @param  \GdImage  $image
     */
    private static function encode($image): ?string
    {
        ob_start();
        $written = imagewebp($image, null, self::QUALITY);
        $encoded = ob_get_clean();

        if ($written !== true || ! is_string($encoded) || $encoded === '') {
            return null;
        }

        return $encoded;
    }
}
