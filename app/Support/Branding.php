<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * One place answers "which logo", for the web, the sign-in screen and the emails.
 *
 * A centre that uploaded its own logo is the answer for that centre; otherwise the
 * platform's own file ships in the repository and is used as it is. Nothing is embedded
 * in a template, so replacing the file or the row changes every screen at once.
 */
final class Branding
{
    /**
     * The centre's uploaded logo, or null when it has none: the app shows nothing
     * rather than a picture of its own making.
     */
    public static function logoUrl(?string $providerId = null): ?string
    {
        return self::stored($providerId);
    }

    /**
     * The same logo with its white background taken out, or null when the centre has none.
     *
     * A coloured header draws this one: the original, with a white card behind the artwork,
     * reads as a white square on a coloured surface. A centre that uploaded a PNG which was
     * already transparent has no second copy, and a screen that gets null draws the original.
     */
    public static function logoTransparentUrl(?string $providerId = null): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        $row = DB::table('provider_logos')
            ->where('provider_id', $providerId)
            ->first(['transparent_checksum']);

        if ($row === null || $row->transparent_checksum === null) {
            return null;
        }

        return '/api/v1/providers/'.$providerId.'/logo?variant=transparent&v='.substr((string) $row->transparent_checksum, 0, 12);
    }

    /**
     * The texture the centre put behind its coloured surfaces, or null when it has none.
     *
     * A surface that gets null keeps its flat colour: a pattern is a choice, never a
     * requirement, and a centre that never uploaded one looks exactly as it did before.
     */
    public static function patternUrl(?string $providerId = null): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        $row = DB::table('provider_patterns')
            ->where('provider_id', $providerId)
            ->first(['checksum']);

        if ($row === null) {
            return null;
        }

        // Versioned by the bytes: a replaced pattern is a changed address, so no screen
        // draws yesterday's texture from its cache.
        return '/api/v1/providers/'.$providerId.'/pattern?v='.substr((string) $row->checksum, 0, 12);
    }

    /** The square mark a favicon or a launcher icon needs, or null when the centre has none. */
    public static function iconUrl(?string $providerId = null): ?string
    {
        return self::stored($providerId);
    }

    /**
     * The centre's own logo, versioned by the bytes it holds.
     *
     * The row is the source: a file on the application's disk survives neither a deploy
     * nor a host without a public disk, so the logo is served from a route whose query
     * carries the checksum. Changing the logo changes the URL, which is what makes every
     * screen - the web, the sign-in page, the app and the reports - show the new one
     * without a cache to clear.
     */
    private static function stored(?string $providerId): ?string
    {
        if ($providerId === null || $providerId === '') {
            return null;
        }

        $row = DB::table('provider_logos')
            ->where('provider_id', $providerId)
            ->first(['checksum']);

        if ($row !== null) {
            // Relative: the browser talks to the web app's own origin, which forwards
            // the request to this one. An absolute address bakes in whichever host built
            // it, and a picture that names the wrong host is a broken image everywhere.
            return '/api/v1/providers/'.$providerId.'/logo?v='.substr((string) $row->checksum, 0, 12);
        }

        // A logo uploaded by a build that kept a file on the public disk: the same route
        // answers for it, so the address stays on this origin. `asset()` here named the
        // API's own host, and the browser draws through the web app's proxy - an address
        // naming another host is a picture that never loads.
        $path = DB::table('providers')->where('id', $providerId)->value('logo_path');

        return is_string($path) && $path !== '' ? '/api/v1/providers/'.$providerId.'/logo' : null;
    }

    /** The sizes the sign-in page offers, and the class each one draws at. */
    public const LOGO_SIZES = ['small', 'medium', 'large'];

    /** Where the logo may sit on the sign-in page. */
    public const LOGO_POSITIONS = ['inside_card', 'top_center', 'top_right', 'top_left'];

    /**
     * The centre's identity as the sign-in page draws it.
     *
     * One place decides it, so the sign-in page never invents a size or a place: the
     * manager sets them on the centre and every sign-in page follows. A centre with no
     * logo answers with the name alone, and the settings that would move a logo are not
     * offered for it.
     *
     * @return array{url: ?string, name: ?string, size: string, position: string}
     */
    public static function signInIdentity(?string $providerId = null): array
    {
        $providerId = $providerId ?? CurrentClinic::providerId();

        if ($providerId === null) {
            return ['url' => null, 'name' => null, 'size' => 'medium', 'position' => 'top_center'];
        }

        $row = DB::table('providers')
            ->where('id', $providerId)
            ->first(['display_name', 'logo_size', 'logo_position']);

        if ($row === null) {
            return ['url' => null, 'name' => null, 'size' => 'medium', 'position' => 'top_center'];
        }

        /** @var array<string, mixed> $data */
        $data = (array) $row;

        $size = in_array($data['logo_size'] ?? null, self::LOGO_SIZES, true) ? (string) $data['logo_size'] : 'medium';
        $position = in_array($data['logo_position'] ?? null, self::LOGO_POSITIONS, true)
            ? (string) $data['logo_position']
            : 'top_center';

        $hasLogo = DB::table('provider_logos')->where('provider_id', $providerId)->exists();

        return [
            'url' => $hasLogo ? self::logoUrl($providerId) : null,
            'name' => $data['display_name'] === null ? null : (string) $data['display_name'],
            'size' => $size,
            'position' => $position,
        ];
    }
}
