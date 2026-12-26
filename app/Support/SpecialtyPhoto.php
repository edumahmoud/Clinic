<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A specialty's picture, answered from one place.
 *
 * The row is the source, and the URL carries the checksum of the bytes: a picture that
 * changes changes its address, so the app and the console both draw the new one without a
 * cache to clear.
 */
final class SpecialtyPhoto
{
    /**
     * Whether the table is there, asked once per request.
     *
     * A deployment can reach production before the migration that creates the table -
     * it happened once, and the specialties read answered 500 for it. A picture that
     * cannot be read is a specialty drawn without one, which is the state every centre
     * was in before this feature: not an error the whole list should die of.
     */
    private static ?bool $ready = null;

    private static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('specialty_photos');
    }

    public static function urlFor(?string $specialtyId): ?string
    {
        if ($specialtyId === null || $specialtyId === '' || ! self::ready()) {
            return null;
        }

        $checksum = DB::table('specialty_photos')
            ->where('specialty_id', $specialtyId)
            ->value('checksum');

        return is_string($checksum)
            ? route('specialties.photo.show', ['specialty' => $specialtyId, 'v' => substr($checksum, 0, 12)], false)
            : null;
    }

    /**
     * The pictures of a whole list, in one query.
     *
     * @param  array<int, string>  $specialtyIds
     * @return array<string, string>
     */
    public static function urlsFor(array $specialtyIds): array
    {
        if ($specialtyIds === [] || ! self::ready()) {
            return [];
        }

        $rows = DB::table('specialty_photos')
            ->whereIn('specialty_id', $specialtyIds)
            ->pluck('checksum', 'specialty_id')
            ->all();

        $urls = [];

        foreach ($rows as $id => $checksum) {
            $urls[(string) $id] = route('specialties.photo.show', [
                'specialty' => (string) $id,
                'v' => substr((string) $checksum, 0, 12),
            ], false);
        }

        return $urls;
    }
}
