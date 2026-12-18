<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Payments\Gateway\WebhookRejected;
use App\Payments\OnlinePaymentRefused;
use App\Payments\OnlinePayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Collecting online, and hearing back from the provider.
 *
 * Two very different callers share this file. Starting a payment and refunding one are
 * staff actions behind the tenant gate, the finance capability and the G-01 launch gate.
 * The callback is the provider talking: it has no session, no tenant and no token, so the
 * only thing that authenticates it is the signature over the body, checked in the gateway
 * before anything is read from it.
 */
final class OnlinePaymentController extends Controller
{
    public function __construct(private readonly OnlinePayments $payments) {}

    public function start(Request $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);
        $this->authorizeBranch($provider, $obligation, $user);

        try {
            $payload = $this->payments->start($provider, $obligation, $user);

            // A second click inside the checkout window gets the live checkout back: that
            // is a 200 replay, not a second intent.
            return response()->json($payload, ($payload['reused'] ?? false) === true ? 200 : 201);
        } catch (OnlinePaymentRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }

    public function refund(Request $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);
        $this->authorizeBranch($provider, $obligation, $user);

        $data = $request->validate([
            'amount_minor' => ['required', 'integer', 'min:1'],
        ]);

        // A refund is money leaving through a third party, so the key is not optional:
        // inventing one here would make every retry look like a new refund.
        $key = $request->header('Idempotency-Key');

        if (! is_string($key) || trim($key) === '') {
            return response()->json(['reason' => 'idempotency_key_required'], 422);
        }

        try {
            $outcome = $this->payments->refund($provider, $obligation, (int) $data['amount_minor'], $user, trim($key));

            // A replay is the first request's answer again, not a second refund.
            return response()->json($outcome, ($outcome['replayed'] ?? false) === true ? 200 : 201);
        } catch (OnlinePaymentRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }

    /**
     * The provider's callback.
     *
     * Answers 200 for anything that was recorded, including a duplicate and an event that
     * belongs to no intent, because a provider retries a non-200 and there is nothing to
     * gain from that. A callback that cannot be verified gets a 400 and changes nothing.
     */
    public function webhook(Request $request, string $gateway): JsonResponse
    {
        try {
            return response()->json($this->payments->settle($gateway, $request));
        } catch (WebhookRejected $rejected) {
            return response()->json(['reason' => $rejected->reason], $rejected->status);
        } catch (OnlinePaymentRefused $refused) {
            return response()->json(['reason' => $refused->reason], $refused->status);
        }
    }

    /**
     * The appointment's branch decides, not the branch in the query string.
     */
    private function authorizeBranch(string $provider, string $obligation, string $userId): void
    {
        $branchId = DB::table('payment_obligations as obligations')
            ->join('appointments as appointments', function ($join): void {
                $join->on('appointments.id', '=', 'obligations.appointment_id')
                    ->on('appointments.provider_id', '=', 'obligations.provider_id');
            })
            ->where('obligations.provider_id', $provider)
            ->where('obligations.id', $obligation)
            ->value('appointments.branch_id');

        if ($branchId === null) {
            throw new OnlinePaymentRefused('obligation_not_found', 404);
        }

        abort_unless(
            (new ProviderAccess($userId))->mayActOnBranch($provider, 'finance', (string) $branchId),
            403,
            'branch_scope_forbidden',
        );
    }

    private function user(Request $request): string
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        return (string) $user->id;
    }
}
