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
 * person do, which action, and when - plus the one a person types, which is a name.
 *
 * A row is a fact for the database and not for a person: it carries an actor's id, an
 * entity's id and a key for the action. The screen that prints it needs the words, so
 * every row is answered with the actor's name, the branch's name and a label for the
 * thing it happened to, resolved here in a handful of queries rather than one per row.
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
            'branch_id' => ['nullable', 'uuid'],
            'q' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        // A branch filter is only honest if the branch is this provider's: an id from
        // another centre would answer an empty page that looks like "nothing happened".
        if (isset($filters['branch_id'])) {
            $belongs = DB::table('branches')
                ->where('provider_id', $provider)
                ->where('id', (string) $filters['branch_id'])
                ->exists();

            abort_if($belongs === false, 404, 'branch_not_found');
        }

        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 50)));
        $search = isset($filters['q']) ? trim((string) $filters['q']) : '';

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
                isset($filters['branch_id']),
                static fn ($query) => $query->where('branch_id', (string) $filters['branch_id'])
            )
            ->when(
                isset($filters['actor_user_id']),
                static fn ($query) => $query->where('actor_user_id', (string) $filters['actor_user_id'])
            )
            ->when(
                isset($filters['action']),
                static fn ($query) => $query->where('action', (string) $filters['action'])
            )
            // The typed question is a person's name, a booking reference or the id of the
            // thing itself. A name is not on this row, so it is asked of the people table
            // and the answer narrows this one.
            ->when(
                $search !== '',
                static function ($query) use ($search): void {
                    $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%';

                    $query->where(function ($inner) use ($like): void {
                        $inner->where('action', 'like', $like)
                            ->orWhere('entity_id', 'like', $like)
                            ->orWhereIn(
                                'actor_user_id',
                                DB::table('users')->select('id')->where('name', 'like', $like)
                            );
                    });
                }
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

        /** @var array<int, array<string, mixed>> $rows */
        $rows = array_map(static fn (object $row): array => (array) $row, $page->items());

        $actors = self::actors($rows);
        $branches = self::branches($rows);
        $entities = self::entities($rows);

        return response()->json([
            'data' => array_map(static function (array $entry) use ($actors, $branches, $entities): array {
                $actor = $entry['actor_user_id'] === null ? null : (string) $entry['actor_user_id'];
                $branch = $entry['branch_id'] === null ? null : (string) $entry['branch_id'];
                $entity = $entry['entity_id'] === null ? null : (string) $entry['entity_id'];

                return [
                    'id' => (string) $entry['id'],
                    'action' => (string) $entry['action'],
                    'entity_type' => (string) $entry['entity_type'],
                    'entity_id' => $entry['entity_id'],
                    // The thing it happened to, in words: «E-0033 · سارة سعيد», a member's
                    // name, a service's name. Null when the row names no entity, or names
                    // one that has since been deleted - the action still reads on its own.
                    'entity_label' => $entity === null ? null : ($entities[$entity] ?? null),
                    'branch_id' => $entry['branch_id'],
                    'branch_name' => $branch === null ? null : ($branches[$branch] ?? null),
                    'actor_user_id' => $entry['actor_user_id'],
                    'actor_name' => $actor === null ? null : ($actors[$actor] ?? null),
                    'actor_role' => (string) $entry['actor_role'],
                    'before' => self::decode($entry['before_state']),
                    'after' => self::decode($entry['after_state']),
                    'ip_address' => $entry['ip_address'],
                    'occurred_at' => $entry['occurred_at'],
                ];
            }, $rows),
            'meta' => [
                'total' => $page->total(),
                'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /**
     * The people who made the recorded changes, by id.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private static function actors(array $rows): array
    {
        $ids = self::ids($rows, 'actor_user_id');

        if ($ids === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = DB::table('users')->whereIn('id', $ids)->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private static function branches(array $rows): array
    {
        $ids = self::ids($rows, 'branch_id');

        if ($ids === []) {
            return [];
        }

        /** @var array<string, string> $names */
        $names = DB::table('branches')->whereIn('id', $ids)->pluck('name', 'id')->all();

        return $names;
    }

    /**
     * What each recorded entity is called, in the fewest queries that cover the types the
     * log actually records. A type this method does not know answers nothing rather than
     * a raw id: the screen falls back to the action's own sentence.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private static function entities(array $rows): array
    {
        $byType = [];

        foreach ($rows as $row) {
            if ($row['entity_id'] === null || $row['entity_id'] === '') {
                continue;
            }

            $byType[(string) $row['entity_type']][] = (string) $row['entity_id'];
        }

        $labels = [];

        // A visit, named the way the desk names it: its reference and whose it was.
        if (isset($byType['appointment'])) {
            $found = DB::table('appointments as a')
                ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                ->whereIn('a.id', array_values(array_unique($byType['appointment'])))
                ->get(['a.id', 'a.booking_reference', 'p.display_name']);

            foreach ($found as $visit) {
                $labels[(string) $visit->id] = self::join([$visit->booking_reference, $visit->display_name]);
            }
        }

        // Money is named by the visit it sits on, because that is how the desk finds it.
        if (isset($byType['payment_obligation'])) {
            $found = DB::table('payment_obligations as o')
                ->leftJoin('appointments as a', 'a.id', '=', 'o.appointment_id')
                ->leftJoin('patients as p', 'p.id', '=', 'a.patient_id')
                ->whereIn('o.id', array_values(array_unique($byType['payment_obligation'])))
                ->get(['o.id', 'a.booking_reference', 'p.display_name']);

            foreach ($found as $obligation) {
                $labels[(string) $obligation->id] = self::join([$obligation->booking_reference, $obligation->display_name]);
            }
        }

        if (isset($byType['provider_membership'])) {
            $found = DB::table('provider_memberships as m')
                ->join('users as u', 'u.id', '=', 'm.user_id')
                ->whereIn('m.id', array_values(array_unique($byType['provider_membership'])))
                ->get(['m.id', 'u.name']);

            foreach ($found as $member) {
                $labels[(string) $member->id] = (string) $member->name;
            }
        }

        if (isset($byType['provider_service'])) {
            $found = DB::table('provider_services')
                ->whereIn('id', array_values(array_unique($byType['provider_service'])))
                ->get(['id', 'name_ar']);

            foreach ($found as $service) {
                $labels[(string) $service->id] = (string) $service->name_ar;
            }
        }

        // A price is named by the service it prices, which is the only thing a person
        // reading the log is looking for.
        if (isset($byType['offering'])) {
            $found = DB::table('doctor_service_branches as o')
                ->join('provider_services as s', 's.id', '=', 'o.provider_service_id')
                ->whereIn('o.id', array_values(array_unique($byType['offering'])))
                ->get(['o.id', 's.name_ar']);

            foreach ($found as $offering) {
                $labels[(string) $offering->id] = (string) $offering->name_ar;
            }
        }

        if (isset($byType['specialty'])) {
            $found = DB::table('specialties')
                ->whereIn('id', array_values(array_unique($byType['specialty'])))
                ->get(['id', 'name']);

            foreach ($found as $specialty) {
                $labels[(string) $specialty->id] = (string) $specialty->name;
            }
        }

        if (isset($byType['branch'])) {
            $found = DB::table('branches')
                ->whereIn('id', array_values(array_unique($byType['branch'])))
                ->get(['id', 'name']);

            foreach ($found as $branch) {
                $labels[(string) $branch->id] = (string) $branch->name;
            }
        }

        return $labels;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, string>
     */
    private static function ids(array $rows, string $column): array
    {
        $ids = [];

        foreach ($rows as $row) {
            if (($row[$column] ?? null) !== null && $row[$column] !== '') {
                $ids[(string) $row[$column]] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * The parts of a label, joined the way the desk writes one: «E-0033 · سارة سعيد».
     *
     * @param  array<int, mixed>  $parts
     */
    private static function join(array $parts): string
    {
        $kept = [];

        foreach ($parts as $part) {
            if ($part === null || $part === '') {
                continue;
            }

            $kept[] = (string) $part;
        }

        return implode(' · ', $kept);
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
