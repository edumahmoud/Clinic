<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Auth\Credentials;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The one sign-in screen for every role.
 *
 * Who someone is comes from their account, and what they may do comes from the grants
 * they already hold: this screen decides nothing about permissions, it only proves the
 * password and starts the session the API already trusts.
 */
#[Layout('components.layouts.guest')]
final class Login extends Component
{
    #[Validate('required|string|email:rfc|max:254')]
    public string $email = '';

    #[Validate('required|string')]
    public string $password = '';

    public bool $failed = false;

    public function signIn(Credentials $credentials): void
    {
        $this->validate();

        $user = $credentials->authenticate($this->email, $this->password, request()->ip());

        // The web is the clinic team's. A patient books and follows their visits in the
        // app, and letting them in here would open the team's screens to them, so the
        // door says where their account works instead of pretending the password failed.
        if (! $this->belongsToTheTeam((string) $user->id)) {
            $this->failed = true;
            $this->addError('email', (string) __('app.auth.patient_app_only'));

            return;
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);

        // A Livewire update request carries the session; a component test does not.
        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $user->forceFill(['last_authenticated_at' => now()])->save();

        $this->redirectRoute('app.home', navigate: true);
    }

    /**
     * Does this account work for a clinic, or run the platform?
     *
     * A patient account holds neither: it was made by the app, and the app is where it
     * signs in.
     */
    private function belongsToTheTeam(string $userId): bool
    {
        if (DB::table('provider_memberships')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists()
        ) {
            return true;
        }

        return DB::table('platform_role_assignments')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists();
    }

    public function render(): mixed
    {
        return view('livewire.login');
    }
}
