<?php

declare(strict_types=1);

namespace App\Media;

/**
 * A logo that can sit on a coloured surface.
 *
 * A clinic's logo usually arrives as a JPEG, or as a PNG drawn on a white card: put either
 * of them on the console's coloured header and the logo is a white square with a picture
 * in it. This takes the white away - the near-white background and the soft edge around
 * the artwork - and leaves the drawing itself, so the same logo sits on the header, on the
 * sign-in screen and on a pale page without a card behind it.
 *
 * Nothing is invented: a pixel the artwork actually paints stays as it is, the background
 * becomes transparent, and the two-pixel band where they meet keeps a share of its alpha
 * so the edge does not turn into a staircase. A picture with no white background at all
 * (a photograph of a façade, a logo on a dark plate) comes back unchanged, and the caller
 * keeps the original.
 */
final class LogoTransparency
{
    /** Above this, a pixel is the background; below it, the pixel is the artwork. */
    private const WHITE = 246;

    /** The band the edge is feathered across, so the artwork keeps a clean outline. */
    private const EDGE = 232;

    /**
     * The logo with its white background removed, or null when there is nothing to remove.
     *
     * @return array{bytes: string, mime_type: string, removed: int}|null
     */
    public static function strip(string $bytes): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagewebp')) {
            return null;
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        $width = imagesx($image);
        $height = imagesy($image);
        $removed = 0;

        // Corners first: a logo on a white card is white at the edges, and a logo that is
        // already transparent there has nothing for this to do. Four corners agreeing is
        // the cheap proof that the background is a flat colour rather than artwork.
        foreach ([[0, 0], [$width - 1, 0], [0, $height - 1], [$width - 1, $height - 1]] as [$x, $y]) {
            $rgba = imagecolorat($image, $x, $y);
            $alpha = ($rgba >> 24) & 0x7F;
            $red = ($rgba >> 16) & 0xFF;
            $green = ($rgba >> 8) & 0xFF;
            $blue = $rgba & 0xFF;

            if ($alpha > 8 || min($red, $green, $blue) < self::WHITE) {
                imagedestroy($image);

                return null;
            }
        }

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgba = imagecolorat($image, $x, $y);
                $red = ($rgba >> 16) & 0xFF;
                $green = ($rgba >> 8) & 0xFF;
                $blue = $rgba & 0xFF;
                $lightest = min($red, $green, $blue);

                if ($lightest >= self::WHITE) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $red, $green, $blue, 127));
                    $removed++;

                    continue;
                }

                if ($lightest > self::EDGE) {
                    // The edge: the closer to white, the more of it goes. This is what
                    // keeps a drawn logo's outline smooth instead of cut out with scissors.
                    $share = ($lightest - self::EDGE) / (self::WHITE - self::EDGE);
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $red, $green, $blue, (int) round(127 * $share)));
                }
            }
        }

        if ($removed === 0) {
            imagedestroy($image);

            return null;
        }

        ob_start();
        imagewebp($image, null, 90);
        $stripped = (string) ob_get_clean();
        imagedestroy($image);

        if ($stripped === '') {
            return null;
        }

        return ['bytes' => $stripped, 'mime_type' => 'image/webp', 'removed' => $removed];
    }
}
