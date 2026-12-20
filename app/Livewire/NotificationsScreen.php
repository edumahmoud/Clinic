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
                'link' => $this->link($notification['provider_id'], $notification['event_type'], $payload),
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
     * Where «فتح» goes: the reader's own side of the clinic, not the patient's.
     *
     * A clinic manager who is told a visit was rescheduled wants the visit, and the
     * patient app page is a dead end for them. So the link follows the reader's role at
     * this provider: a doctor opens the record, the desk opens the day the visit is on,
     * the money screens open the receipt, and only a patient is sent to the patient app.
     * A broadcast opens nowhere: the inbox is the message.
     *
     * @param  array<string, mixed>  $payload
     */
    private function link(mixed $providerId, mixed $eventType, array $payload): ?string
    {
        if (! is_string($providerId) || $providerId === '') {
            return null;
        }

        $type = (string) $eventType;

        if ($type === 'message.broadcast') {
            return null;
        }

        $appointmentId = isset($payload['appointment_id']) && is_string($payload['appointment_id'])
            ? $payload['appointment_id']
            : null;

        $branchId = isset($payload['branch_id']) && is_string($payload['branch_id'])
            ? $payload['branch_id']
            : null;

        $access = new ProviderAccess($this->userId());

        // The doctor reads the visit in the room it happened in: the record screen.
        if ($appointmentId !== null && $access->hasRole($providerId, 'doctor')) {
            return route('doctor.record', ['provider' => $providerId, 'appointment' => $appointmentId]);
        }

        $staff = $access->hasRole($providerId, 'provider_supervisor')
            || $access->hasRole($providerId, 'booking_employee')
            || $access->hasRole($providerId, 'accountant');

        if ($staff) {
            if ($appointmentId !== null && in_array($type, ['payment.recorded', 'payment.refunded'], true)) {
                return url('/app/'.$providerId.'/appointments/'.$appointmentId.'/receipt');
            }

            return $branchId === null
                ? route('desk', ['provider' => $providerId])
                : route('desk', ['provider' => $providerId, 'branch' => $branchId]);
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
