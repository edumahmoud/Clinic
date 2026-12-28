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
 * becomes transparent, and the edge keeps a share of its alpha so the outline does not turn
 * into a staircase. A picture with no white background at all (a photograph of a façade, a
 * logo on a dark plate) comes back unchanged, and the caller keeps the original.
 *
 * The edge is where a cut-out goes wrong. A pixel on the outline is the artwork seen over
 * white, so its own colour is mostly white: keep that colour and the outline reads as a
 * pale halo on every dark surface. Each edge pixel is therefore measured against the ink
 * it fades out of and its white share is divided back out, and the outermost sliver of the
 * fade is dropped. What is left blends into whatever colour sits behind it.
 */
final class LogoTransparency
{
    /** At or above this, a pixel is the white card. */
    private const WHITE = 248;

    /** Below this, a pixel is the artwork itself, not an edge fading into white. */
    private const INK = 170;

    /** The fade is never divided by less than this: a pale logo is still a logo. */
    private const FLOOR = 90.0;

    /** The outermost sliver of the soft edge goes, which is where the pale rim lived. */
    private const ERODE = 0.35;

    /** How far, in pixels, to look for the ink an edge fades out of. */
    private const NEAR = 4;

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

        $ink = self::inkAround($image, $width, $height);
        $removed = 0;

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $rgba = imagecolorat($image, $x, $y);
                $red = ($rgba >> 16) & 0xFF;
                $green = ($rgba >> 8) & 0xFF;
                $blue = $rgba & 0xFF;
                $lightest = min($red, $green, $blue);

                if ($lightest >= self::WHITE) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 0, 0, 0, 127));
                    $removed++;

                    continue;
                }

                // How much of this pixel is ink: the white card takes no share of it, and
                // the colour it fades out of says how far from white a full pixel is.
                $denominator = max(255.0 - self::inkAt($ink, $x, $y), self::FLOOR);
                $coverage = min(1.0, max(0.0, (255.0 - $lightest) / $denominator));

                if ($coverage < 1.0) {
                    $coverage = max(0.0, ($coverage - self::ERODE) / (1.0 - self::ERODE));
                }

                if ($coverage <= 0.0) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 0, 0, 0, 127));

                    continue;
                }

                // The pixel is the artwork seen over white: take the white back out, so
                // what is left is the artwork at its own share of alpha and no pale rim.
                $white = (1.0 - $coverage) * 255.0;
                imagesetpixel($image, $x, $y, imagecolorallocatealpha(
                    $image,
                    self::channel(($red - $white) / $coverage),
                    self::channel(($green - $white) / $coverage),
                    self::channel(($blue - $white) / $coverage),
                    (int) round(127 * (1.0 - $coverage)),
                ));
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

    /**
     * The darkest ink within a few pixels of each point, on a quarter-size copy.
     *
     * A soft edge is measured against the colour it fades out of. Reading that from the
     * full picture for every pixel is the expensive part of this, and the answer does not
     * change much over four pixels, so it is read once per four-pixel square.
     *
     * @return array<int, array<int, float>> the ink colour's lightest channel, per cell
     */
    private static function inkAround(\GdImage $image, int $width, int $height): array
    {
        $scale = self::NEAR;
        $smallWidth = max(1, intdiv($width, $scale));
        $smallHeight = max(1, intdiv($height, $scale));

        $small = imagecreatetruecolor($smallWidth, $smallHeight);

        if ($small === false) {
            return [];
        }

        imagecopyresampled($small, $image, 0, 0, 0, 0, $smallWidth, $smallHeight, $width, $height);

        $ink = [];

        for ($y = 0; $y < $smallHeight; $y++) {
            $row = [];

            for ($x = 0; $x < $smallWidth; $x++) {
                $rgba = imagecolorat($small, $x, $y);
                $lightest = min(($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF);
                // A cell with no ink in it offers no answer, so it steps out of the way.
                $row[$x] = $lightest < self::INK ? (float) $lightest : 255.0;
            }

            $ink[$y] = $row;
        }

        imagedestroy($small);

        // Across, then down: a 3x3 window on the small copy is the four-pixel reach the
        // full picture asked for, at a cost that does not grow with the picture.
        foreach ($ink as $y => $row) {
            $width2 = count($row);

            foreach ($row as $x => $value) {
                $ink[$y][$x] = min($value, $row[max(0, $x - 1)], $row[min($width2 - 1, $x + 1)]);
            }
        }

        $rows = count($ink);

        foreach ($ink as $y => $row) {
            foreach ($row as $x => $value) {
                $ink[$y][$x] = min(
                    $value,
                    $ink[max(0, $y - 1)][$x],
                    $ink[min($rows - 1, $y + 1)][$x],
                );
            }
        }

        return $ink;
    }

    /**
     * The ink around one pixel of the full picture.
     *
     * The map is read smoothly rather than in four-pixel squares: a square answer jumps at
     * every boundary, and a jump in the coverage is a seam across the artwork.
     *
     * @param  array<int, array<int, float>>  $ink
     */
    private static function inkAt(array $ink, int $x, int $y): float
    {
        $rows = count($ink);

        if ($rows === 0) {
            return 255.0;
        }

        $columns = count($ink[0]);
        $scale = self::NEAR;
        $fx = ($x + 0.5) / $scale - 0.5;
        $fy = ($y + 0.5) / $scale - 0.5;
        $x0 = max(0, min($columns - 1, (int) floor($fx)));
        $y0 = max(0, min($rows - 1, (int) floor($fy)));
        $x1 = max(0, min($columns - 1, $x0 + 1));
        $y1 = max(0, min($rows - 1, $y0 + 1));
        $tx = $fx - floor($fx);
        $ty = $fy - floor($fy);

        $top = $ink[$y0][$x0] * (1.0 - $tx) + $ink[$y0][$x1] * $tx;
        $bottom = $ink[$y1][$x0] * (1.0 - $tx) + $ink[$y1][$x1] * $tx;

        return $top * (1.0 - $ty) + $bottom * $ty;
    }

    /** One colour channel, kept inside what a pixel can hold. */
    private static function channel(float $value): int
    {
        return (int) max(0, min(255, round($value)));
    }
}
