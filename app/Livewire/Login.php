<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Auth\Credentials;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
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

    public function render(): mixed
    {
        return view('livewire.login');
    }
}
