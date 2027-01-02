<?php

declare(strict_types=1);

namespace App\Display;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The links that open a branch's waiting room, and nothing else.
 *
 * A token is 32 random bytes in hex, shown to the person who made it and never again: only
 * its SHA-256 is stored, so a copy of the database is not a copy of every screen on every
 * wall. Resolving reads the row on every request - there is no cache between a revocation
 * and the next request - and a revoked or unknown token is simply not a token.
 *
 * The plaintext exists in this class for exactly one request: the one that creates it.
 */
final class DisplayTokens
{
    /** A token the wall screen can carry in a URL: 64 hex characters, nothing guessable. */
    public const LENGTH = 64;

    /**
     * Issue a link for one branch's screen.
     *
     * @return array{id: string, token: string}
     */
    public static function issue(string $providerId, string $branchId, string $label, ?string $userId): array
    {
        $token = bin2hex(random_bytes(self::LENGTH / 2));
        $id = (string) Str::uuid();

        DB::table('provider_display_tokens')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'label' => $label,
            'token_hash' => self::hash($token),
            'created_by_user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['id' => $id, 'token' => $token];
    }

    /**
     * The screen a token belongs to, or null for anything else - unknown, revoked, or a
     * branch that has since been suspended.
     *
     * @return array{id: string, provider_id: string, branch_id: string, label: string}|null
     */
    public static function resolve(string $token): ?array
    {
        if (strlen($token) !== self::LENGTH || preg_match('/^[0-9a-f]+$/', $token) !== 1) {
            return null;
        }

        $row = DB::table('provider_display_tokens as t')
            ->join('branches as b', 'b.id', '=', 't.branch_id')
            ->where('t.token_hash', self::hash($token))
            ->whereNull('t.revoked_at')
            ->where('b.status', 'active')
            ->select(['t.id', 't.provider_id', 't.branch_id', 't.label'])
            ->first();

        return $row === null ? null : (array) $row;
    }

    /**
     * Say the screen was alive, at most once a minute.
     *
     * A wall polls all day; a write on every poll is a write nobody needs. A minute is
     * enough to answer "is this monitor still on".
     */
    public static function seen(string $id): void
    {
        DB::table('provider_display_tokens')
            ->where('id', $id)
            ->where(function ($query): void {
                $query->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinute());
            })
            ->update(['last_seen_at' => now()]);
    }

    /** Revoke one device's link. Returns false when it was already revoked or unknown. */
    public static function revoke(string $providerId, string $tokenId): bool
    {
        return DB::table('provider_display_tokens')
            ->where('id', $tokenId)
            ->where('provider_id', $providerId)
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]) === 1;
    }

    /**
     * Take one device's record out of the list for good.
     *
     * Revoking leaves the row behind so the list can say a screen was once here and is
     * not any more. A manager who is tidying up the list is saying something different:
     * the record itself is what he wants gone, and a row that is deleted reads as no
     * screen at all - the token is not resolvable either way, because the row is not
     * there to be found.
     */
    public static function forget(string $providerId, string $tokenId): bool
    {
        return DB::table('provider_display_tokens')
            ->where('id', $tokenId)
            ->where('provider_id', $providerId)
            ->delete() === 1;
    }

    /** Empty a branch's list of screens. Returns how many records went. */
    public static function forgetBranch(string $providerId, string $branchId): int
    {
        return DB::table('provider_display_tokens')
            ->where('provider_id', $providerId)
            ->where('branch_id', $branchId)
            ->delete();
    }

    /**
     * The screens a branch has, without their secrets: there is nothing to return but the
     * label, the last time it read, and whether it still works.
     *
     * @return list<array<string, mixed>>
     */
    public static function forBranch(string $providerId, string $branchId): array
    {
        return DB::table('provider_display_tokens')
            ->where('provider_id', $providerId)
            ->where('branch_id', $branchId)
            ->orderByDesc('created_at')
            ->get()
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'label' => (string) $row->label,
                'last_seen_at' => $row->last_seen_at === null ? null : (string) $row->last_seen_at,
                'revoked_at' => $row->revoked_at === null ? null : (string) $row->revoked_at,
                'created_at' => (string) $row->created_at,
            ])
            ->all();
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
