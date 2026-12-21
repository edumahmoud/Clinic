<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Authorization\ProviderAccess;
use App\Http\Controllers\Concerns\RecordsAudit;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\Broadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A message the centre writes itself, over HTTP.
 *
 * Two halves, and the order matters: the audience is counted first, so the screen can say
 * how many people a message will reach before anybody presses send, and the send itself
 * writes the count, the text and the actor with the message. The audiences are the
 * Livewire composer's audiences exactly - no new one is invented here - and the send is
 * audited with the count, because a message to patients is not a quiet change.
 */
final class ProviderBroadcastController extends Controller
{
    use RecordsAudit;

    public function __construct(private readonly Broadcast $broadcast) {}

    /** How many people this audience and these filters reach right now. */
    public function audience(Request $request, string $provider): JsonResponse
    {
        $this->authorizeManager($request, $provider);

        $data = $request->validate([
            'audience' => ['required', 'in:'.implode(',', Broadcast::AUDIENCES)],
            'branch_id' => ['nullable', 'string'],
            'doctor_profile_id' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $people = $this->broadcast->audience($provider, (string) $data['audience'], $this->filters($data));

        return response()->json(['audience' => (string) $data['audience'], 'count' => count($people)]);
    }

    public function store(Request $request, string $provider): JsonResponse
    {
        $this->authorizeManager($request, $provider);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'audience' => ['required', 'in:'.implode(',', Broadcast::AUDIENCES)],
            'branch_id' => ['nullable', 'string'],
            'doctor_profile_id' => ['nullable', 'string'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            // The composer asks the sender to confirm the audience and the count they were
            // shown. Without that confirmation nothing is sent.
            'confirmed' => ['accepted'],
            'expected_count' => ['required', 'integer', 'min:1'],
        ]);

        $filters = $this->filters($data);

        $result = $this->broadcast->send(
            $provider,
            $this->userId($request),
            (string) $data['title'],
            (string) $data['body'],
            (string) $data['audience'],
            $filters,
            (int) $data['expected_count'],
        );

        $this->audit($request, $provider, 'message.broadcast_sent', 'broadcast', $result['broadcast_id'], [], [
            'audience' => (string) $data['audience'],
            'recipients' => $result['recipients'],
            'title' => (string) $data['title'],
        ]);

        return response()->json([
            'broadcast_id' => $result['broadcast_id'],
            'recipients' => $result['recipients'],
        ], 201);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    private function filters(array $data): array
    {
        $filters = [
            'branch_id' => isset($data['branch_id']) ? (string) $data['branch_id'] : '',
            'doctor_profile_id' => isset($data['doctor_profile_id']) ? (string) $data['doctor_profile_id'] : '',
            'from' => isset($data['from']) ? (string) $data['from'] : '',
            'to' => isset($data['to']) ? (string) $data['to'] : '',
        ];

        return array_filter($filters, static fn (string $value): bool => $value !== '');
    }

    private function authorizeManager(Request $request, string $provider): void
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        abort_unless(
            (new ProviderAccess((string) $user->id))->hasRole($provider, 'provider_supervisor'),
            403,
            'supervisor_required',
        );
    }

    private function userId(Request $request): ?string
    {
        $user = $request->user();

        return $user instanceof User ? (string) $user->id : null;
    }
}
