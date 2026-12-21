<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Support\ShellContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Everything the centre has told this person, newest first.
 *
 * The same screen serves a patient, a doctor, the desk and the accountant: the inbox is
 * the person's, and what they may open is decided by the link each notification carries,
 * not by the screen. A notification that came from a visit opens that visit; one that
 * was a message has nothing to open.
 */
#[Layout('components.layouts.app')]
final class NotificationsScreen extends Component
{
    /** How many rows are shown before "load more". */
    private const PAGE = 30;

    public int $shown = self::PAGE;

    public function loadMore(): void
    {
        $this->shown += self::PAGE;
    }

    public function open(string $id): void
    {
        $userId = $this->userId();

        DB::table('notifications')
            ->where('user_id', $userId)
            ->where('id', $id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function markAllRead(): void
    {
        DB::table('notifications')
            ->where('user_id', $this->userId())
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function render(): mixed
    {
        $userId = $this->userId();

        $rows = DB::table('notifications')
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit($this->shown)
            ->get(['id', 'event_type', 'payload', 'read_at', 'created_at', 'provider_id'])
            ->all();

        $items = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $notification */
            $notification = (array) $row;
            /** @var array<string, mixed> $payload */
            $payload = json_decode((string) $notification['payload'], true) ?: [];

            $items[] = [
                'id' => (string) $notification['id'],
                'event_type' => (string) $notification['event_type'],
                'title' => $this->title($notification['event_type'], $payload),
                'body' => $this->body($notification['event_type'], $payload),
                'unread' => $notification['read_at'] === null,
                'at' => $notification['created_at'],
                'link' => $this->link($notification['provider_id'], $payload),
            ];
        }

        return view('livewire.notifications-screen', [
            'items' => $items,
            'unread' => DB::table('notifications')->where('user_id', $userId)->whereNull('read_at')->count(),
            'canBroadcast' => $this->canBroadcast(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function title(mixed $eventType, array $payload): string
    {
        $key = 'app.notifications.types.'.(string) $eventType;

        if (__($key) !== $key) {
            return __($key);
        }

        return isset($payload['title']) && is_string($payload['title'])
            ? $payload['title']
            : __('app.notifications.generic_title');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function body(mixed $eventType, array $payload): string
    {
        if (isset($payload['body']) && is_string($payload['body'])) {
            return $payload['body'];
        }

        $parts = array_filter([
            isset($payload['booking_reference']) ? (string) $payload['booking_reference'] : null,
            isset($payload['branch_name']) ? (string) $payload['branch_name'] : null,
            isset($payload['doctor_name']) ? (string) $payload['doctor_name'] : null,
        ], static fn (?string $value): bool => $value !== null && $value !== '');

        return $parts === [] ? __('app.notifications.generic_body') : implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function link(mixed $providerId, array $payload): ?string
    {
        if (! is_string($providerId) || $providerId === '') {
            return null;
        }

        return route('patient.app', ['provider' => $providerId]);
    }

    private function canBroadcast(): bool
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return false;
        }

        $providerId = ShellContext::defaultProvider((string) $user->id);

        return $providerId !== null
            && (new ProviderAccess((string) $user->id))->hasRole($providerId, 'provider_supervisor');
    }

    private function userId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }
}
