<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Pricing\Offers;
use App\Support\ServicePhoto;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * The provider's bookable catalogue: its services and the offerings that make a
 * service bookable with a doctor at a branch.
 *
 * Reaching this method means the `provider.access` middleware already authorised
 * the tenant.
 */
final class CatalogueController extends Controller
{
    public function index(string $provider): JsonResponse
    {
        $services = DB::table('provider_services as s')
            ->leftJoin('service_categories as c', function ($join) use ($provider): void {
                $join->on('c.id', '=', 's.category_id')->where('c.provider_id', '=', $provider);
            })
            ->where('s.provider_id', $provider)
            ->where('s.status', 'active')
            ->orderBy('s.name_en')
            ->get([
                's.id',
                's.service_code',
                // The letter this service's references start with, so the screen can say
                // what a booking of it will look like - and which letter is already taken.
                's.booking_letter',
                's.name_ar',
                's.name_en',
                's.default_duration_minutes',
                // What the service is: a plain consultation, a treatment the doctor opens,
                // or the follow-up charge that is priced when it is taken.
                's.kind',
                's.category_id',
                'c.name as category_name',
            ])
            ->map(static fn (object $row): array => [
                'id' => (string) ((array) $row)['id'],
                'service_code' => (string) ((array) $row)['service_code'],
                'booking_letter' => ((array) $row)['booking_letter'] === null ? null : (string) ((array) $row)['booking_letter'],
                'name_ar' => (string) ((array) $row)['name_ar'],
                'name_en' => (string) ((array) $row)['name_en'],
                'default_duration_minutes' => (int) ((array) $row)['default_duration_minutes'],
                'kind' => (string) ((array) $row)['kind'],
                // The clinic's own grouping, when it made one: null is a service the
                // centre has not filed, not a name the endpoint failed to send.
                'category_id' => ((array) $row)['category_id'] === null ? null : (string) ((array) $row)['category_id'],
                'category_name' => ((array) $row)['category_name'] === null ? null : (string) ((array) $row)['category_name'],
                'photo_url' => ServicePhoto::urlFor((string) ((array) $row)['id']),
            ]);

        // One question for the whole page: is any offer live here at all? Usually not,
        // and then no row costs a query. The rule stays where it lives, in Offers::best.
        $hasLiveOffer = DB::table('price_offers')
            ->where('provider_id', $provider)
            ->where('status', 'active')
            ->where('starts_at', '<=', now()->utc()->toDateTimeString())
            ->where('ends_at', '>', now()->utc()->toDateTimeString())
            ->exists();

        // An offering is a service sold for a doctor at a branch, and the screen reads it
        // as one row: without the service's own names it had nothing to print but the word
        // «خدمة». The names travel with the row, in both languages, so a screen never has
        // to join the catalogue itself to say what is being sold.
        $offerings = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('service_categories as c', function ($join) use ($provider): void {
                $join->on('c.id', '=', 's.category_id')->where('c.provider_id', '=', $provider);
            })
            ->where('o.provider_id', $provider)
            // A branch may hide a service the centre still sells. The console asks for
            // those too, so a hidden row is a switch someone can find again; every other
            // reader - the desk, the booking screen, the patient - asks without the flag
            // and is offered only what is shown.
            ->when(
                request()->boolean('include_hidden'),
                static fn ($query) => $query->whereIn('o.status', ['active', 'paused']),
                static fn ($query) => $query->where('o.status', 'active'),
            )
            ->orderBy('o.created_at')
            ->get([
                'o.id',
                'o.status',
                'o.provider_service_id',
                'o.doctor_profile_id',
                'o.branch_id',
                'o.booking_mode',
                'o.duration_minutes',
                'o.price_minor',
                'o.currency',
                'o.collection_policy',
                's.service_code',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                's.category_id',
                'c.name as category_name',
            ])
            ->map(function (object $row) use ($hasLiveOffer, $provider): array {
                /** @var array<string, mixed> $offering */
                $offering = (array) $row;

                return [
                    'id' => (string) $offering['id'],
                    'service_id' => (string) $offering['provider_service_id'],
                    'service_code' => $offering['service_code'] === null ? null : (string) $offering['service_code'],
                    'service_name_ar' => $offering['service_name_ar'] === null ? null : (string) $offering['service_name_ar'],
                    'service_name_en' => $offering['service_name_en'] === null ? null : (string) $offering['service_name_en'],
                    'category_id' => $offering['category_id'] === null ? null : (string) $offering['category_id'],
                    'category_name' => $offering['category_name'] === null ? null : (string) $offering['category_name'],
                    'doctor_profile_id' => (string) $offering['doctor_profile_id'],
                    'branch_id' => $offering['branch_id'] === null ? null : (string) $offering['branch_id'],
                    'booking_mode' => (string) $offering['booking_mode'],
                    'duration_minutes' => (int) $offering['duration_minutes'],
                    'price_minor' => $offering['price_minor'] === null ? null : (int) $offering['price_minor'],
                    // The desk quotes the price the patient pays: an offer here is the
                    // same one the patient sees, so both sides say the same number.
                    'offer' => $hasLiveOffer
                        ? app(Offers::class)->shape(
                            $provider,
                            $offering['price_minor'] === null ? null : (int) $offering['price_minor'],
                            (string) $offering['provider_service_id'],
                            (string) $offering['doctor_profile_id'],
                            $offering['branch_id'] === null ? null : (string) $offering['branch_id'],
                        )
                        : null,
                    'currency' => (string) $offering['currency'],
                    'collection_policy' => (string) $offering['collection_policy'],
                    // Shown here or hidden from this branch. The console draws the switch
                    // from this, and the patient never sees the row at all.
                    'status' => (string) $offering['status'],
                ];
            });

        return response()->json([
            'services' => $services,
            'offerings' => $offerings,
        ]);
    }
}
