<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Campaigns\CampaignSender;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The composed messages: what a person writes, who it reaches, and what went out.
 *
 * The grant is the centre's own manager, and it is scoped by the path: the manager of one
 * centre is checked against *that* centre's grant, so holding the role somewhere else
 * answers no. Reception, the call centre, the accountant and a doctor are refused with a
 * sentence they can read rather than a button that is not there, and the call centre has
 * no such screen in its app at all.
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
        } catch (QueryException $failure) {
            // A refused insert is not a refused audience: the screen must not tell the
            // sender nobody will receive it when the truth is that the write failed.
            throw $failure;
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

        $access = new ProviderAccess((string) $user->id);

        if (! $access->hasRole($provider, 'provider_supervisor')) {
            abort(response()->json([
                'reason' => 'campaign_send_forbidden',
                'message' => 'الرسائل التي يكتبها إنسان يرسلها مدير المركز وحده.',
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
