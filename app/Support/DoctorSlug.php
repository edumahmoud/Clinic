<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * A doctor's name as an address can carry it.
 *
 * Minted from the name the person signs in with, unique across the platform (a doctor
 * profile is not tied to one centre), and kept once it exists: a rename does not move the
 * address, because the address is a place people return to.
 */
final class DoctorSlug
{
    /** @var array<string, string> */
    private static array $slugs = [];

    /** @var array<string, string> */
    private static array $ids = [];

    public static function of(string $doctorProfileId): string
    {
        if ($doctorProfileId === '') {
            return '';
        }

        if (isset(self::$slugs[$doctorProfileId])) {
            return self::$slugs[$doctorProfileId];
        }

        $row = DB::table('doctor_profiles as d')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.id', $doctorProfileId)
            ->first(['d.id', 'd.slug', 'u.name']);

        if ($row === null) {
            return self::$slugs[$doctorProfileId] = $doctorProfileId;
        }

        /** @var array<string, mixed> $doctor */
        $doctor = (array) $row;

        $slug = is_string($doctor['slug'] ?? null) && $doctor['slug'] !== ''
            ? (string) $doctor['slug']
            : self::mint($doctorProfileId, (string) ($doctor['name'] ?? ''));

        self::$ids[$slug] = $doctorProfileId;

        return self::$slugs[$doctorProfileId] = $slug;
    }

    public static function idFor(string $slug): ?string
    {
        if (isset(self::$ids[$slug])) {
            return self::$ids[$slug];
        }

        $id = DB::table('doctor_profiles')->where('slug', $slug)->value('id');

        if (! is_string($id)) {
            return null;
        }

        self::$ids[$slug] = $id;

        return $id;
    }

    public static function flush(): void
    {
        self::$slugs = [];
        self::$ids = [];
    }

    private static function mint(string $doctorProfileId, string $name): string
    {
        $base = ProviderSlug::latin($name);

        if ($base === '') {
            $base = 'doctor';
        }

        $slug = $base;
        $suffix = 2;

        while (DB::table('doctor_profiles')->where('slug', $slug)->where('id', '!=', $doctorProfileId)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        DB::table('doctor_profiles')->where('id', $doctorProfileId)->update(['slug' => $slug, 'updated_at' => now()]);

        return $slug;
    }
}
