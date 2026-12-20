<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Notifications\Broadcast;
use App\Support\Display;
use App\Support\ShellContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The manager writes a message, sees who it reaches, and sends it once.
 *
 * The preview is the same call that resolves the recipients at send time, so what the
 * manager sees is what will happen: the count is not an estimate made by the screen. The
 * log below the form is the record of what was already sent.
 */
#[Layout('components.layouts.app')]
final class BroadcastComposer extends Component
{
    public string $title = '';

    public string $body = '';

    public string $audience = 'all';

    public string $branch = '';

    public string $doctor = '';

    public string $from = '';

    public string $to = '';

    /** The last preview the manager asked for, in people. */
    public ?int $preview = null;

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(): void
    {
        $this->authorizeManager();
    }

    public function previewAudience(): void
    {
        $this->preview = count(app(Broadcast::class)->audience($this->providerId(), $this->audience, $this->filters()));
        $this->notice = null;
        $this->refusal = null;
    }

    public function send(): void
    {
        $this->authorizeManager();

        $this->validate([
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:2000'],
            'audience' => ['required', 'in:'.implode(',', Broadcast::AUDIENCES)],
        ]);

        $result = app(Broadcast::class)->send(
            $this->providerId(),
            $this->userId(),
            $this->title,
            $this->body,
            $this->audience,
            $this->filters(),
        );

        $this->preview = $result['recipients'];
        $this->notice = __('app.notifications.sent', ['count' => Display::number($result['recipients'])]);
        $this->title = '';
        $this->body = '';
    }

    /**
     * @return array<string, string>
     */
    private function filters(): array
    {
        return array_filter([
            'branch_id' => $this->branch,
            'doctor_profile_id' => $this->doctor,
            'from' => $this->from,
            'to' => $this->to,
        ], static fn (string $value): bool => $value !== '');
    }

    public function render(): mixed
    {
        $providerId = $this->providerId();

        return view('livewire.broadcast-composer', [
            'audiences' => Broadcast::AUDIENCES,
            'branches' => DB::table('branches')->where('provider_id', $providerId)->orderBy('code')->get(['id', 'name'])->all(),
            // A doctor belongs to a centre through the services it offers there, so the
            // list is the centre's own offerings and not a column on the doctor.
            'doctors' => DB::table('doctor_service_branches as o')
                ->join('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->where('o.provider_id', $providerId)
                ->distinct()
                ->orderBy('u.name')
                ->get(['d.id', 'u.name'])
                ->all(),
            'log' => DB::table('notification_broadcasts as b')
                ->leftJoin('users as u', 'u.id', '=', 'b.actor_user_id')
                ->where('b.provider_id', $providerId)
                ->orderByDesc('b.created_at')
                ->limit(20)
                ->get(['b.id', 'b.title', 'b.audience', 'b.recipient_count', 'b.created_at', 'u.name as actor'])
                ->all(),
        ]);
    }

    private function providerId(): string
    {
        $providerId = ShellContext::defaultProvider($this->userId());

        if ($providerId === null) {
            abort(403);
        }

        return $providerId;
    }

    private function userId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }

    private function authorizeManager(): void
    {
        $userId = $this->userId();
        $providerId = ShellContext::defaultProvider($userId);

        if ($providerId === null || ! (new ProviderAccess($userId))->hasRole($providerId, 'provider_supervisor')) {
            abort(403);
        }
    }
}
