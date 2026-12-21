<?php

declare(strict_types=1);

namespace App\Booking;

use App\Authorization\ProviderAccess;
use App\Support\FeatureGate;
use Carbon\CarbonImmutable;

/**
 * What this caller may do to this visit, decided by the server.
 *
 * The client renders buttons from this answer and from nothing else: no role name
 * ever reaches the browser. Each entry is the conjunction of four facts - the
 * state machine's own table, the payment-first rule, the caller's capability on
 * the visit's own branch, and the launch gate that guards the transition routes -
 * so a button that is offered is a request that will not be refused.
 */
final class VisitActions
{
    /**
     * @param  array<string, mixed>  $row  the visit row: status, branch_id, starts_at
     * @param  array{obligation_id: string|null, amount_due_minor: int, collected: bool}  $money
     * @return array<string, bool>
     */
    public static function forRow(array $row, ProviderAccess $access, string $providerId, array $money): array
    {
        $branchId = $row['branch_id'] === null ? null : (string) $row['branch_id'];
        $status = (string) $row['status'];

        // G-06 guards the four transition routes: with the gate closed none of them
        // answers, so none of them may be offered.
        $operations = FeatureGate::enabled('G-06')
            && $access->mayActOnBranch($providerId, 'operations', $branchId);

        $finance = $access->mayActOnBranch($providerId, 'finance', $branchId);

        return [
            'check_in' => $operations && AppointmentTransitions::target('check-in', $status) !== null,
            // Collection first: a visit starts only once the ledger says it is paid.
            'start' => $operations
                && $money['collected']
                && AppointmentTransitions::target('start', $status) !== null,
            'complete' => $operations && AppointmentTransitions::target('complete', $status) !== null,
            'no_show' => $operations
                && AppointmentTransitions::target('no-show', $status) !== null
                && self::pastGrace($row),
            'collect' => $finance && $money['amount_due_minor'] > 0,
            'receipt' => $finance,
        ];
    }

    /** The same grace the lifecycle applies before a visit can be called a no-show. */
    private static function pastGrace(array $row): bool
    {
        if (! isset($row['starts_at']) || $row['starts_at'] === null) {
            return false;
        }

        $grace = (int) config('scheduling.no_show_grace_minutes', 0);

        return now()->gte(CarbonImmutable::parse((string) $row['starts_at'], 'UTC')->addMinutes($grace));
    }
}
