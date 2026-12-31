<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * A branch manager's write lands in his own branch, and nowhere else.
 *
 * The routes that carry a branch in their path say which branch they write; the ones that
 * carry an offering or a slot say it through the row. Both are read here, so the refusal
 * comes from the resource rather than from a query string the caller controls. A member
 * who is not a branch manager is not this middleware's business.
 *
 * It runs after `provider.access`, so the caller is already a member of the provider.
 */
final class EnsureBranchManagerBranch
{
    public function handle(Request $request, Closure $next): Response
    {
        $providerId = $request->route('provider');

        abort_unless(is_string($providerId) && $providerId !== '', 404);

        $user = $request->user();
        abort_if($user === null, 401);

        $isBranchManager = DB::table('provider_memberships')
            ->where('provider_id', $providerId)
            ->where('user_id', (string) $user->id)
            ->where('status', 'active')
            ->where('post', 'branch_manager')
            ->exists();

        if (! $isBranchManager) {
            return $next($request);
        }

        $branchId = $request->route('branch');

        if (! is_string($branchId) || $branchId === '') {
            $offeringId = $request->route('offering');

            if (is_string($offeringId) && $offeringId !== '') {
                $branchId = DB::table('doctor_service_branches')
                    ->where('provider_id', $providerId)
                    ->where('id', $offeringId)
                    ->value('branch_id');
            }
        }

        if (! is_string($branchId) || $branchId === '') {
            $slotId = $request->route('slot');

            if (is_string($slotId) && $slotId !== '') {
                $branchId = DB::table('appointment_slots')
                    ->where('provider_id', $providerId)
                    ->where('id', $slotId)
                    ->value('branch_id');
            }
        }

        abort_unless(is_string($branchId) && $branchId !== '', 403, 'هذا الإجراء يحتاج فرعًا.');

        // The grant, not the post, is the authority: his `staff` grant is written on the
        // branch he runs, and a grant made for one branch never writes another's week.
        $allowed = DB::table('provider_capability_assignments as c')
            ->join('provider_memberships as m', 'm.id', '=', 'c.membership_id')
            ->where('c.provider_id', $providerId)
            ->where('m.provider_id', $providerId)
            ->where('m.user_id', (string) $user->id)
            ->where('m.status', 'active')
            ->where('c.capability', 'staff')
            ->where('c.status', 'active')
            ->whereNull('c.revoked_at')
            ->where(static function ($query) use ($branchId): void {
                $query->whereNull('c.branch_id')->orWhere('c.branch_id', $branchId);
            })
            ->exists();

        abort_unless($allowed, 403, 'هذا الفرع ليس فرعك.');

        return $next($request);
    }
}
