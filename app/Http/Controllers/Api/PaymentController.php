<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Audit\AuditLog;
use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecordPaymentRequest;
use App\Http\Requests\SetObligationAmountRequest;
use App\Http\Requests\VoidObligationRequest;
use App\Models\User;
use App\Payments\ObligationService;
use App\Payments\PaymentOutcome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What a visit costs, and what was actually taken for it.
 *
 * Staff record cash and refunds against an obligation behind the provider tenant
 * gate; a patient can only read the obligation for their own appointment. Nothing
 * here talks to a payment gateway: this is the record of money, not a way to move
 * it.
 */
final class PaymentController extends Controller
{
    public function __construct(private readonly ObligationService $obligations) {}

    public function showForPatient(Request $request, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $visit = DB::table('appointments as appointments')
            ->join('patients as patients', 'patients.id', '=', 'appointments.patient_id')
            ->where('appointments.id', $appointment)
            ->where('patients.user_id', (string) $user->id)
            ->first(['appointments.provider_id', 'appointments.plan_item_id']);

        if ($visit === null) {
            throw new NotFoundHttpException(__('errors.not_found.obligation'));
        }

        /** @var array<string, mixed> $row */
        $row = (array) $visit;
        $providerId = (string) $row['provider_id'];
        $planItemId = $row['plan_item_id'] === null ? null : (string) $row['plan_item_id'];

        // The visit's own obligation first. A visit that belongs to a plan item is paid
        // for through the item, so when the visit carries no obligation of its own the
        // item's is the one the patient owes, and it is answered instead of "nothing".
        $record = DB::table('payment_obligations')
            ->where('provider_id', $providerId)
            ->where('appointment_id', $appointment)
            ->first();

        if ($record === null && $planItemId !== null) {
            $record = DB::table('payment_obligations')
                ->where('provider_id', $providerId)
                ->where('plan_item_id', $planItemId)
                ->first();
        }

        if ($record === null) {
            throw new NotFoundHttpException(__('errors.not_found.obligation'));
        }

        /** @var array<string, mixed> $obligation */
        $obligation = (array) $record;
        $id = (string) $obligation['id'];

        return response()->json([
            'obligation' => [
                'id' => $id,
                'appointment_id' => $appointment,
                'plan_item_id' => $obligation['plan_item_id'] === null ? null : (string) $obligation['plan_item_id'],
                'amount_minor' => $obligation['amount_minor'] === null ? null : (int) $obligation['amount_minor'],
                'paid_minor' => $this->obligations->netPaidFor($id),
                'remaining_minor' => $this->obligations->outstanding($providerId, $id),
                'currency' => (string) $obligation['currency'],
                'collection_policy' => (string) $obligation['collection_policy'],
                'state' => (string) $obligation['state'],
            ],
        ]);
    }

    /**
     * The obligation of one appointment, as the desk reads it before it collects.
     *
     * The patient's own read answers only for their visit; this one answers for the
     * clinic's staff, and only inside the branch their finance grant covers. Additive:
     * the patient's route is untouched.
     */
    public function showForStaff(Request $request, string $provider, string $appointment): JsonResponse
    {
        $user = $this->user($request);

        $visit = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->first(['branch_id', 'plan_item_id']);

        if ($visit === null) {
            throw new NotFoundHttpException('Obligation not found.');
        }

        /** @var array<string, mixed> $row */
        $row = (array) $visit;
        $branchId = $row['branch_id'] === null ? null : (string) $row['branch_id'];
        $planItemId = $row['plan_item_id'] === null ? null : (string) $row['plan_item_id'];

        abort_unless(
            (new ProviderAccess((string) $user->id))->mayActOnBranch($provider, 'collection', $branchId)
            || (new ProviderAccess((string) $user->id))->mayActOnBranch($provider, 'finance', $branchId),
            403,
            'branch_scope_forbidden',
        );

        $record = DB::table('payment_obligations')
            ->where('provider_id', $provider)
            ->where('appointment_id', $appointment)
            ->first();

        if ($record === null && $planItemId !== null) {
            $record = DB::table('payment_obligations')
                ->where('provider_id', $provider)
                ->where('plan_item_id', $planItemId)
                ->first();
        }

        if ($record === null) {
            return response()->json(['obligation' => null]);
        }

        /** @var array<string, mixed> $obligation */
        $obligation = (array) $record;
        $id = (string) $obligation['id'];

        return response()->json([
            'obligation' => [
                'id' => $id,
                'appointment_id' => $appointment,
                // No amount yet is null, not zero: the desk has not priced this visit.
                'amount_minor' => $obligation['amount_minor'] === null ? null : (int) $obligation['amount_minor'],
                'paid_minor' => $this->obligations->netPaidFor($id),
                'remaining_minor' => $this->obligations->outstanding($provider, $id),
                'currency' => (string) $obligation['currency'],
                'collection_policy' => (string) $obligation['collection_policy'],
                'state' => (string) $obligation['state'],
            ],
        ]);
    }

    public function pay(RecordPaymentRequest $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);

        // Taking money is the `collection` capability's, and `finance` is accepted beside
        // it: the same act under the two names the grants already use. A refund is not
        // this act and stays finance's alone.
        $this->authorizeBranch($request, $provider, $obligation, 'collection', 'finance');

        return $this->respond($this->obligations->record(
            $provider,
            $obligation,
            ObligationService::PAYMENT,
            $request->amountMinor(),
            $request->method(),
            (string) $user->id,
            $request->idempotencyKey(),
            $request->reason(),
        ));
    }

    /**
     * The amount a visit costs, decided at the desk.
     *
     * A centre may book a surgery before it quotes it. The price is written here when the
     * patient arrives, by somebody holding the finance capability, and from that moment
     * the visit is collectable. Nothing can be taken before it.
     */
    public function setAmount(SetObligationAmountRequest $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);
        $this->authorizeBranch($request, $provider, $obligation, 'finance');

        $outcome = $this->obligations->setAmount(
            $provider,
            $obligation,
            $request->amountMinor(),
            (string) $user->id,
            $request->reason(),
        );

        if ($outcome->httpStatus() === 200) {
            app(AuditLog::class)->record(
                $provider,
                (string) $user->id,
                'accountant',
                'obligation.amount_set',
                'payment_obligation',
                $obligation,
                [],
                ['amount_minor' => $request->amountMinor()],
                $request->reason(),
                $request->ip(),
            );
        }

        return $this->respond($outcome);
    }

    public function refund(RecordPaymentRequest $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);
        $this->authorizeBranch($request, $provider, $obligation, 'finance');

        return $this->respond($this->obligations->record(
            $provider,
            $obligation,
            ObligationService::REFUND,
            $request->amountMinor(),
            $request->method(),
            (string) $user->id,
            $request->idempotencyKey(),
            $request->reason(),
        ));
    }

    public function void(VoidObligationRequest $request, string $provider, string $obligation): JsonResponse
    {
        $user = $this->user($request);
        $this->authorizeBranch($request, $provider, $obligation, 'finance');

        return $this->respond($this->obligations->void(
            $provider,
            $obligation,
            (string) $user->id,
            $request->reason(),
        ));
    }

    /**
     * Money follows the appointment's branch, not the branch the client named.
     */
    /**
     * @param  string  ...$capabilities  any one of them opens the branch
     */
    private function authorizeBranch(Request $request, string $provider, string $obligation, string ...$capabilities): void
    {
        $user = $this->user($request);

        $branchId = DB::table('payment_obligations as obligations')
            ->join('appointments as appointments', function ($join): void {
                $join->on('appointments.id', '=', 'obligations.appointment_id')
                    ->on('appointments.provider_id', '=', 'obligations.provider_id');
            })
            ->where('obligations.provider_id', $provider)
            ->where('obligations.id', $obligation)
            ->value('appointments.branch_id');

        if ($branchId === null) {
            throw new NotFoundHttpException(__('errors.not_found.obligation'));
        }

        $access = new ProviderAccess((string) $user->id);

        foreach ($capabilities as $capability) {
            if ($access->mayActOnBranch($provider, $capability, (string) $branchId)) {
                return;
            }
        }

        abort(403, 'branch_scope_forbidden');
    }

    private function respond(PaymentOutcome $outcome): JsonResponse
    {
        $body = [
            'state' => $outcome->state,
            'obligation_id' => $outcome->obligationId,
            'reason' => $outcome->reason,
            'replayed' => $outcome->replayed,
        ];

        return response()->json(
            array_filter($body, static fn (mixed $value): bool => $value !== null && $value !== false),
            $outcome->httpStatus(),
        );
    }

    private function user(Request $request): User
    {
        /** @var User|null $user */
        $user = $request->user();

        abort_if($user === null, 401);

        return $user;
    }
}
