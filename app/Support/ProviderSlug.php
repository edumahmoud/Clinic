<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The centre's name in the address bar.
 *
 * A person reads `/app/desk/al-nour`, not `/app/desk/d5eb2c1a-3d0f-4217-…`. The slug is
 * the centre's own name written in Latin letters, kept unique and stable: it is minted
 * once, when the centre is created or when it first needs an address, and it does not
 * follow a rename, because an address people bookmarked must keep working.
 *
 * The UUID is not thrown away: a request that arrives with one is answered with the
 * readable address, so every link already in the wild still lands.
 */
final class ProviderSlug
{
    /** @var array<string, string> */
    private static array $slugs = [];

    /** @var array<string, string> */
    private static array $ids = [];

    /**
     * Arabic letters as the letters a Latin address can carry.
     *
     * @var array<string, string>
     */
    private const LETTERS = [
        'ا' => 'a', 'أ' => 'a', 'إ' => 'e', 'آ' => 'a', 'ٱ' => 'a',
        'ب' => 'b', 'ت' => 't', 'ث' => 'th', 'ج' => 'g', 'ح' => 'h', 'خ' => 'kh',
        'د' => 'd', 'ذ' => 'z', 'ر' => 'r', 'ز' => 'z', 'س' => 's', 'ش' => 'sh',
        'ص' => 's', 'ض' => 'd', 'ط' => 't', 'ظ' => 'z', 'ع' => 'a', 'غ' => 'gh',
        'ف' => 'f', 'ق' => 'q', 'ك' => 'k', 'ل' => 'l', 'م' => 'm', 'ن' => 'n',
        'ه' => 'h', 'و' => 'w', 'ي' => 'y', 'ى' => 'a', 'ة' => 'a', 'ء' => '',
        'ئ' => 'e', 'ؤ' => 'o', 'ﻻ' => 'la', 'پ' => 'p', 'چ' => 'ch', 'ژ' => 'zh',
        'ڤ' => 'v', 'گ' => 'g',
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
    ];

    /**
     * Forget what this request learned.
     *
     * The maps below are per request, and a test that builds a second centre in the
     * same process would otherwise read the first one's answers.
     */
    public static function flush(): void
    {
        self::$slugs = [];
        self::$ids = [];
    }

    /**
     * The slug for one provider id, minted and stored the first time it is asked for.
     */
    public static function of(string $providerId): string
    {
        if ($providerId === '') {
            return '';
        }

        if (isset(self::$slugs[$providerId])) {
            return self::$slugs[$providerId];
        }

        $row = DB::table('providers')->where('id', $providerId)->first(['id', 'slug', 'display_name']);

        if ($row === null) {
            return self::$slugs[$providerId] = $providerId;
        }

        /** @var array<string, mixed> $provider */
        $provider = (array) $row;

        $slug = is_string($provider['slug'] ?? null) && $provider['slug'] !== ''
            ? (string) $provider['slug']
            : self::mint($providerId, (string) ($provider['display_name'] ?? ''));

        self::$ids[$slug] = $providerId;

        return self::$slugs[$providerId] = $slug;
    }

    /**
     * The provider a piece of an address names, whether it is the slug or the UUID.
     *
     * @return array{id: string, slug: string}|null
     */
    public static function resolve(string $value): ?array
    {
        if ($value === '') {
            return null;
        }

        if (Str::isUuid($value)) {
            $row = DB::table('providers')->where('id', $value)->first(['id', 'slug', 'display_name']);

            if ($row === null) {
                return null;
            }

            /** @var array<string, mixed> $provider */
            $provider = (array) $row;

            return [
                'id' => (string) $provider['id'],
                'slug' => self::of((string) $provider['id']),
            ];
        }

        if (isset(self::$ids[$value])) {
            return ['id' => self::$ids[$value], 'slug' => $value];
        }

        $id = DB::table('providers')->where('slug', $value)->value('id');

        if (! is_string($id)) {
            // The address was written before the slug column was filled: the centre's
            // name still spells it, so the first visit to that address mints it.
            foreach (DB::table('providers')->get(['id', 'display_name']) as $row) {
                /** @var array<string, mixed> $provider */
                $provider = (array) $row;

                if (self::latin((string) ($provider['display_name'] ?? '')) !== $value) {
                    continue;
                }

                self::mint((string) $provider['id'], (string) ($provider['display_name'] ?? ''));

                $id = (string) $provider['id'];
                break;
            }
        }

        if (! is_string($id)) {
            return null;
        }

        self::$ids[$value] = $id;

        return ['id' => $id, 'slug' => $value];
    }

    /**
     * The address this request is on, with the identifiers replaced by their names.
     *
     * @param  array<string, string>  $map
     */
    public static function swap(Request $request, array $map): string
    {
        $path = strtr('/'.ltrim($request->path(), '/'), $map);
        $query = $request->getQueryString();

        return $path.($query === null || $query === '' ? '' : '?'.$query);
    }

    /**
     * Writes the centre's name into an address, once, and keeps it.
     */
    private static function mint(string $providerId, string $name): string
    {
        $base = self::latin($name);

        if ($base === '') {
            $base = 'centre';
        }

        $slug = $base;
        $suffix = 2;

        while (DB::table('providers')->where('slug', $slug)->where('id', '!=', $providerId)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        DB::table('providers')->where('id', $providerId)->update(['slug' => $slug, 'updated_at' => now()]);

        return $slug;
    }

    public static function latin(string $name): string
    {
        $latin = strtr($name, self::LETTERS);

        return Str::slug($latin, '-');
    }
}
