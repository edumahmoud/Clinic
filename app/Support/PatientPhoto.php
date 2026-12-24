<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * A patient's picture, addressed from the row that holds it.
 *
 * The address carries a short-lived token, so it has to be built at the moment it
 * is handed out and never written down. It used to be built once, at upload, and
 * stored in `patients.photo_url`; ten minutes later the token inside it expired and
 * every read from then on returned a link the server itself refused with a 403 -
 * a picture that uploaded every time and never appeared.
 *
 * The account's own picture already answers this way (`AccountPhoto::urlFor`): the
 * row is the truth, and the address is drawn from it now.
 */
final class PatientPhoto
{
    /** How long a link stays good for. The row never carries one. */
    public const LINK_MINUTES = 10;

    /** The address the app can load right now, or null when there is no picture. */
    public static function urlFor(?string $patientId): ?string
    {
        if ($patientId === null || $patientId === '') {
            return null;
        }

        return self::link($patientId, self::version($patientId));
    }

    /**
     * The addresses for a whole page of patients, read in one query.
     *
     * A list draws a row per patient, and a lookup per row is twenty-five statements
     * where one answers the same page: the versions for every id it is given come back
     * in a single statement, and the links are built from that.
     *
     * @param  array<int, string|null>  $patientIds
     * @return array<string, string|null> the link for each id, keyed by id
     */
    public static function urlsFor(array $patientIds): array
    {
        $ids = [];

        foreach ($patientIds as $patientId) {
            if ($patientId !== null && $patientId !== '') {
                $ids[$patientId] = $patientId;
            }
        }

        if ($ids === []) {
            return [];
        }

        $versions = self::versions(array_values($ids));

        $urls = [];

        foreach ($ids as $patientId) {
            $urls[$patientId] = self::link($patientId, $versions[$patientId] ?? null);
        }

        return $urls;
    }

    /** The link for one patient, from a version already in hand. */
    private static function link(string $patientId, ?string $version): ?string
    {
        if ($version === null) {
            return null;
        }

        // Built relative and joined to the configured root, so the link carries the
        // deployment's own prefix and scheme.
        return PublicUrl::to(route('patients.photo.show', [
            'patient' => $patientId,
            'v' => $version,
            'token' => self::token($patientId),
        ], false));
    }

    /** A token for this patient, good for one link window from now. */
    public static function token(string $patientId): string
    {
        return Crypt::encryptString(json_encode([
            'patient_id' => $patientId,
            'expires_at' => now()->addMinutes(self::LINK_MINUTES)->getTimestamp(),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * The version of the picture in the row: the first twelve characters of the
     * hash of its bytes. A replaced picture gets a new version, so the app's cache
     * cannot serve the old face.
     */
    public static function version(string $patientId): ?string
    {
        return self::versions([$patientId])[$patientId] ?? null;
    }

    /**
     * The versions for a set of patients, read in one statement.
     *
     * @param  array<int, string>  $patientIds
     * @return array<string, string>
     */
    private static function versions(array $patientIds): array
    {
        if ($patientIds === []) {
            return [];
        }

        $rows = DB::table('patient_photos')
            ->whereIn('patient_id', $patientIds)
            ->get(['patient_id', 'bytes_base64']);

        $versions = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $values */
            $values = (array) $row;

            $bytes = base64_decode((string) ($values['bytes_base64'] ?? ''), true);

            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $versions[(string) ($values['patient_id'] ?? '')] = substr(hash('sha256', $bytes), 0, 12);
        }

        return $versions;
    }

    /** Whether a link is one this server minted for this patient, and still in date. */
    public static function linkIsValid(mixed $token, string $patientId): bool
    {
        if (! is_string($token) || $token === '') {
            return false;
        }

        try {
            /** @var array<string, mixed> $claims */
            $claims = json_decode(Crypt::decryptString($token), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return false;
        }

        return (string) ($claims['patient_id'] ?? '') === $patientId
            && (int) ($claims['expires_at'] ?? 0) >= now()->getTimestamp();
    }
}
