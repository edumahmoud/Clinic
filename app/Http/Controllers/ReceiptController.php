<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Receipts\ReceiptDocument;
use App\Support\Branding;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The receipt for one visit, as the clinic hands it over.
 *
 * Served as a print-ready page: the browser's own "print to PDF" makes the file, so the
 * deployment needs no PDF engine. The numbers, not the format, are what the patient
 * takes away, and they come from `ReceiptDocument` - the same assembly the API answers
 * with, so the page and the app can never disagree about what was collected.
 */
final class ReceiptController extends Controller
{
    public function __construct(private readonly ReceiptDocument $documents) {}

    public function show(Request $request, string $provider, string $appointment): Response
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            abort(403);
        }

        $access = new ProviderAccess((string) $user->id);
        $branchId = DB::table('appointments')
            ->where('provider_id', $provider)
            ->where('id', $appointment)
            ->value('branch_id');

        // A receipt is a money document: only the grant that may handle money opens it,
        // on the branch the visit belongs to.
        if (! is_string($branchId) || ! $access->mayActOnBranch($provider, 'finance', $branchId)) {
            abort(403);
        }

        $document = $this->documents->forVisit($provider, $appointment);

        return response()->view('receipt', [
            'providerId' => $provider,
            'logoUrl' => Branding::logoUrl($provider),
            // The centre's own colour, so its paper carries its identity and not a
            // red the code chose for it.
            'brandColour' => (string) (DB::table('providers')->where('id', $provider)->value('brand_color') ?? '#2d9189'),
            'providerName' => $document['provider_name'],
            'branchName' => $document['branch_name'],
            'branchCity' => $document['branch_city'],
            'patientName' => $document['patient_name'],
            'doctorName' => $document['doctor_name'],
            'serviceName' => $document['service_name'],
            'startsAt' => $document['starts_at'],
            'bookingReference' => $document['booking_reference'],
            'receiptNumber' => $document['receipt_number'],
            'currency' => $document['currency'],
            'amount' => $document['amount_minor'],
            'originalAmount' => $document['original_amount_minor'],
            'discount' => $document['discount_minor'],
            'offerLabel' => $document['offer_label'],
            'paid' => $document['paid_minor'],
            'refunded' => $document['refunded_minor'],
            'remaining' => $document['remaining_minor'],
            'method' => $document['method'],
            'entries' => $document['entries'],
            'printedBy' => (string) $user->name,
            'printedAt' => now(),
        ]);
    }
}
