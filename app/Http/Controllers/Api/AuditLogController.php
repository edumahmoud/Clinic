<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The clinic's own audit trail, newest first.
 *
 * Reachable by the provider's supervisor (`provider.audit`). Filters are the four
 * questions someone actually asks of a log: what happened to this thing, what did this
 * person do, which action, and when.
 */
final class AuditLogController extends Controller
{
    public function index(Request $request, string $provider): JsonResponse
    {
        $filters = $request->validate([
            'entity_type' => ['nullable', 'string', 'max:40'],
            'entity_id' => ['nullable', 'uuid'],
            'actor_user_id' => ['nullable', 'uuid'],
            'action' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 50)));

        $page = DB::table('provider_audit_log')
            ->where('provider_id', $provider)
            ->when(
                isset($filters['entity_type']),
                static fn ($query) => $query->where('entity_type', (string) $filters['entity_type'])
            )
            ->when(
                isset($filters['entity_id']),
                static fn ($query) => $query->where('entity_id', (string) $filters['entity_id'])
            )
            ->when(
                isset($filters['actor_user_id']),
                static fn ($query) => $query->where('actor_user_id', (string) $filters['actor_user_id'])
            )
            ->when(
                isset($filters['action']),
                static fn ($query) => $query->where('action', (string) $filters['action'])
            )
            ->when(
                isset($filters['from']),
                static fn ($query) => $query->where('occurred_at', '>=', (string) $filters['from'])
            )
            ->when(
                isset($filters['to']),
                static fn ($query) => $query->where('occurred_at', '<=', (string) $filters['to'])
            )
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => array_map(static function (object $row): array {
                /** @var array<string, mixed> $entry */
                $entry = (array) $row;

                return [
                    'id' => (string) $entry['id'],
                    'action' => (string) $entry['action'],
                    'entity_type' => (string) $entry['entity_type'],
                    'entity_id' => $entry['entity_id'],
                    'branch_id' => $entry['branch_id'],
                    'actor_user_id' => $entry['actor_user_id'],
                    'actor_role' => (string) $entry['actor_role'],
                    'before' => self::decode($entry['before_state']),
                    'after' => self::decode($entry['after_state']),
                    'ip_address' => $entry['ip_address'],
                    'occurred_at' => $entry['occurred_at'],
                ];
            }, $page->items()),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(mixed $raw): ?array
    {
        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $decoded = json_decode($raw, true);

        return is_array($decoded) ? $decoded : null;
    }
}
