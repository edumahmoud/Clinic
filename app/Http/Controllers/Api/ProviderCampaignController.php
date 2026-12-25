<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Campaigns\CampaignSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * The composed messages: what a person writes, who it reaches, and what went out.
 *
 * The grant is the platform administrator's alone - an account-level role, not a seniority
 * inside one centre - so a centre manager cannot send on the centre's behalf and the call
 * centre has no such surface at all. A role that cannot send is refused with a sentence it
 * can read: hiding a control leaves the person wondering whether they are on the wrong
 * page, and it leaves the API open to whatever else can reach it.
 */
final class ProviderCampaignController extends Controller
{
    public function __construct(private readonly CampaignSender $sender) {}

    public function index(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $rows = DB::table('notification_campaigns as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.composed_by_user_id')
            ->where('c.provider_id', $provider)
            ->orderByDesc('c.created_at')
            ->limit(50)
            ->get(['c.id', 'c.type', 'c.title', 'c.audience_size', 'c.status', 'c.sent_at', 'u.name as composed_by']);

        return response()->json([
            'data' => array_map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'type' => (string) $row->type,
                'title' => (string) $row->title,
                'audience_size' => (int) $row->audience_size,
                'status' => (string) $row->status,
                'sent_at' => $row->sent_at,
                'composed_by' => $row->composed_by,
            ], $rows->all()),
        ]);
    }

    public function preview(Request $request, string $provider): JsonResponse
    {
        $this->authorise($request, $provider);

        $audience = $request->input('audience');
        $filters = is_array($audience) ? $audience : [];

        return response()->json($this->sender->preview($provider, $filters));
    }

    public function store(Request $request, string $provider): JsonResponse
    {
        $user = $this->authorise($request, $provider);

        try {
            $result = $this->sender->send($provider, (string) $user->id, [
                'type' => (string) $request->input('type', 'offer'),
                'title' => (string) $request->input('title', ''),
                'body_ar' => (string) $request->input('body_ar', ''),
                'body_en' => $request->input('body_en'),
                'audience' => $request->input('audience'),
            ]);
        } catch (RuntimeException $refusal) {
            return response()->json([
                'reason' => $refusal->getMessage(),
                'message' => $this->sentence($refusal->getMessage()),
            ], 422);
        }

        return response()->json($result, 201);
    }

    private function authorise(Request $request, string $provider): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 401);

        if (! Gate::forUser($user)->allows('platform_admin')) {
            abort(response()->json([
                'reason' => 'campaign_send_forbidden',
                'message' => 'الرسائل التي يكتبها إنسان يرسلها مدير المنصة وحده.',
            ], 403));
        }

        return $user;
    }

    private function sentence(string $reason): string
    {
        return match ($reason) {
            'campaign_needs_words' => 'العرض يحتاج عنوانًا ونصًا قبل الإرسال.',
            'campaign_has_no_audience' => 'لا أحد في هذه القائمة يستقبل العروض الآن.',
            default => 'تعذّر إرسال العرض.',
        };
    }
}
