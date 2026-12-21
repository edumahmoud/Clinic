<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\FeatureGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The platform's own view: the audit trail across every centre, and the launch gates.
 *
 * Both run behind `platform.admin`, the account-level grant. A centre's supervisor reads
 * their own trail at `providers/{provider}/audit-log`; this is the same table read across
 * tenants, which is why it is here and not there.
 */
final class PlatformAuditController extends Controller
{
    /**
     * One page of the trail, newest first, with the filters the console offers.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', '20')));
        $provider = $request->query('provider_id');
        $action = $request->query('action');
        $entityType = $request->query('entity_type');
        $actor = $request->query('actor_user_id');
        $from = $request->query('from');
        $to = $request->query('to');

        $page = DB::table('provider_audit_log as l')
            ->leftJoin('providers as p', 'p.id', '=', 'l.provider_id')
            ->when(is_string($provider) && $provider !== '', static fn ($query) => $query->where('l.provider_id', $provider))
            ->when(is_string($action) && $action !== '', static fn ($query) => $query->where('l.action', $action))
            ->when(is_string($entityType) && $entityType !== '', static fn ($query) => $query->where('l.entity_type', $entityType))
            ->when(is_string($actor) && $actor !== '', static fn ($query) => $query->where('l.actor_user_id', $actor))
            ->when(is_string($from) && $from !== '', static fn ($query) => $query->where('l.occurred_at', '>=', $from.' 00:00:00'))
            ->when(is_string($to) && $to !== '', static fn ($query) => $query->where('l.occurred_at', '<=', $to.' 23:59:59'))
            ->orderByDesc('l.occurred_at')
            ->paginate($perPage, [
                'l.id',
                'l.provider_id',
                'l.action',
                'l.entity_type',
                'l.entity_id',
                'l.branch_id',
                'l.actor_user_id',
                'l.actor_role',
                'l.before_state',
                'l.after_state',
                'l.ip_address',
                'l.occurred_at',
                'p.display_name as provider_name',
            ]);

        return response()->json([
            'data' => array_map(static function (object $row): array {
                /** @var array<string, mixed> $entry */
                $entry = (array) $row;

                return [
                    'id' => (string) $entry['id'],
                    'provider_id' => (string) $entry['provider_id'],
                    'provider_name' => $entry['provider_name'] === null ? null : (string) $entry['provider_name'],
                    'action' => (string) $entry['action'],
                    'entity_type' => (string) $entry['entity_type'],
                    'entity_id' => $entry['entity_id'] === null ? null : (string) $entry['entity_id'],
                    'branch_id' => $entry['branch_id'] === null ? null : (string) $entry['branch_id'],
                    'actor' => [
                        'user_id' => $entry['actor_user_id'] === null ? null : (string) $entry['actor_user_id'],
                        'role' => (string) $entry['actor_role'],
                    ],
                    'before' => self::decode($entry['before_state']),
                    'after' => self::decode($entry['after_state']),
                    'ip_address' => $entry['ip_address'] === null ? null : (string) $entry['ip_address'],
                    'occurred_at' => (string) $entry['occurred_at'],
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
     * The launch gates as this deployment has them, and nothing that writes them.
     *
     * A gate is a boundary that waits for an owner's decision, not a preference: it is
     * turned on in the deployment's own configuration, once the decision it waits for is
     * recorded. So this endpoint reads the state and the reason it is closed, and offers
     * no way to flip it from a screen.
     */
    public function settings(): JsonResponse
    {
        /** @var array<string, mixed> $gates */
        $gates = (array) config('gates', []);

        $rows = [];

        foreach (FeatureGate::all() as $id) {
            /** @var array<string, mixed> $gate */
            $gate = (array) ($gates[$id] ?? []);

            $rows[] = [
                'id' => $id,
                'name' => FeatureGate::name($id),
                'enabled' => (bool) ($gate['enabled'] ?? false),
                'message' => (bool) ($gate['enabled'] ?? false) ? '' : FeatureGate::message($id),
            ];
        }

        return response()->json([
            'gates' => $rows,
            // Said once, so a client does not have to guess why there is no PATCH here.
            'editable' => false,
            'reason' => 'gates_are_deployment_configuration',
        ]);
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function decode(mixed $value): ?array
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
