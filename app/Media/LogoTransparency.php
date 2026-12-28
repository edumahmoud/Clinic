<?php

declare(strict_types=1);

namespace App\Media;

/**
 * A logo that can sit on a coloured surface.
 *
 * A clinic's logo usually arrives as a JPEG, or as a PNG drawn on a white card: put either
 * of them on the console's coloured header and the logo is a white square with a picture
 * in it. This takes the white away and leaves the drawing itself, so the same logo sits on
 * the header, on the sign-in screen and on a pale page without a card behind it.
 *
 * Each pixel is the artwork seen through however much white is in front of it, so its
 * alpha is how far it is from white and its colour is the artwork with that white divided
 * back out. Dividing the white out is what keeps the ink its own colour: a stroke stays
 * the colour the designer picked instead of turning pale, and the soft edge where it meets
 * the card is the same ink at a lower share, not a rim of white.
 *
 * The distance is measured against the ink the pixel belongs to, not against a fixed 255:
 * a saturated ink reaches its own floor long before white, and measuring it against pure
 * white would leave the middle of every stroke slightly transparent - the same dulling,
 * only harder to see. A picture with no white background at all (a photograph of a façade,
 * a logo on a dark plate) comes back unchanged, and the caller keeps the original.
 */
final class LogoTransparency
{
    /** At or above this, a pixel is the white card. */
    private const WHITE = 248;

    /** Below this, a pixel is ink: the colour the artwork is drawn in. */
    private const INK = 140;

    /** A window with less ink than this has no answer to give, and its pixels are card. */
    private const INK_SHARE = 0.02;

    /** The white distance is never divided by less than this, so a pale logo stays a logo. */
    private const FLOOR = 30.0;

    /** How far, in pixels, to look for the ink a pixel belongs to. */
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

                $inkHere = self::inkAt($ink, $x, $y);

                if ($lightest >= self::WHITE || $inkHere >= self::WHITE) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 0, 0, 0, 127));
                    $removed++;

                    continue;
                }

                // How far this pixel is from white, measured against how far its own ink
                // is: a full stroke comes out at 1, the card at 0, the edge in between.
                $alpha = min(1.0, max(0.0, (255.0 - $lightest) / max(255.0 - $inkHere, self::FLOOR)));

                if ($alpha <= 0.0) {
                    imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, 0, 0, 0, 127));

                    continue;
                }

                // The pixel is the artwork seen over white: divide that white back out, so
                // the ink keeps its own colour and the edge is ink at a lower share.
                $white = (1.0 - $alpha) * 255.0;
                imagesetpixel($image, $x, $y, imagecolorallocatealpha(
                    $image,
                    self::channel(($red - $white) / $alpha),
                    self::channel(($green - $white) / $alpha),
                    self::channel(($blue - $white) / $alpha),
                    (int) round(127 * (1.0 - $alpha)),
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
     * The ink each part of the picture is drawn in, as an average on a quarter-size copy.
     *
     * A logo is a handful of inks over one card, and the ink does not change from pixel to
     * pixel, so the answer is read once per four-pixel square and shared. Reading it per
     * pixel would be the expensive half of this for the same numbers.
     *
     * @return array<int, array<int, float>>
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
        $isInk = [];

        for ($y = 0; $y < $smallHeight; $y++) {
            for ($x = 0; $x < $smallWidth; $x++) {
                $rgba = imagecolorat($small, $x, $y);
                $lightest = min(($rgba >> 16) & 0xFF, ($rgba >> 8) & 0xFF, $rgba & 0xFF);

                if ($lightest <= self::INK) {
                    $ink[$y][$x] = (float) $lightest;
                    $isInk[$y][$x] = 1.0;

                    continue;
                }

                $ink[$y][$x] = 0.0;
                $isInk[$y][$x] = 0.0;
            }
        }

        imagedestroy($small);

        // Two running sums over the ink cells, so the window costs the same wherever it is.
        $sum = self::boxSum($ink, $smallWidth, $smallHeight);
        $count = self::boxSum($isInk, $smallWidth, $smallHeight);
        $cells = (2 * self::NEAR + 1) ** 2;

        for ($y = 0; $y < $smallHeight; $y++) {
            for ($x = 0; $x < $smallWidth; $x++) {
                $share = $count[$y][$x] / $cells;

                // No ink in reach: this is card, and nothing here has a colour to keep.
                $ink[$y][$x] = $share < self::INK_SHARE || $count[$y][$x] <= 0.0
                    ? 255.0
                    : $sum[$y][$x] / $count[$y][$x];
            }
        }

        return $ink;
    }

    /**
     * The sum over a square window around every cell of a map.
     *
     * @param  array<int, array<int, float>>  $map
     * @return array<int, array<int, float>>
     */
    private static function boxSum(array $map, int $width, int $height): array
    {
        $radius = self::NEAR;
        $rows = [];

        // Across first, into a padded row, then down over those rows.
        for ($y = 0; $y < $height; $y++) {
            $prefix = [0.0];

            for ($x = 0; $x < $width; $x++) {
                $prefix[$x + 1] = $prefix[$x] + $map[$y][$x];
            }

            for ($x = 0; $x < $width; $x++) {
                $from = max(0, $x - $radius);
                $to = min($width - 1, $x + $radius);
                $rows[$y][$x] = $prefix[$to + 1] - $prefix[$from];
            }
        }

        $sums = [];

        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $total = 0.0;

                for ($dy = max(0, $y - $radius); $dy <= min($height - 1, $y + $radius); $dy++) {
                    $total += $rows[$dy][$x];
                }

                $sums[$y][$x] = $total;
            }
        }

        return $sums;
    }

    /**
     * The ink around one pixel of the full picture, read smoothly between cells.
     *
     * A cell-sized answer jumps at every boundary, and a jump in the alpha is a seam
     * across the artwork.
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
