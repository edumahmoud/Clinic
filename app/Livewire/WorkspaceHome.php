<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Membership\Workspace;
use App\Models\User;
use App\Support\ShellContext;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The first screen after signing in: where this person works.
 *
 * It lists what the membership query already answers and links to the desk only where
 * the caller holds the grant the desk will check again on its own. No rule is decided
 * here; a link is a convenience, and every action behind it is authorised by
 * ProviderAccess on the server.
 */
#[Layout('components.layouts.app')]
final class WorkspaceHome extends Component
{
    public function render(): mixed
    {
        $user = Auth::guard('web')->user();

        $workspace = $user instanceof User ? (new Workspace)->forUser((string) $user->id) : [];

        return view('livewire.workspace-home', [
            'entries' => $workspace,
            'roleLabel' => $user instanceof User
                ? ShellContext::roleLabel((string) $user->id, $workspace[0]['provider_id'] ?? null)
                : null,
        ]);
    }
}
