<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Auth\AccountOnboarding;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * The screen where a member replaces the password the clinic chose for them.
 *
 * It is the one screen an account holding a temporary password can reach, and the
 * only thing it does is move that account off the password somebody else knows. The
 * current password is required here too: proving you hold it is what makes the change
 * a step the member took, not a step somebody who found an open session took.
 */
#[Layout('components.layouts.app')]
final class ChangePassword extends Component
{
    use GuardsRepeatedSubmission;

    #[Validate('required|string')]
    public string $currentPassword = '';

    #[Validate('required|string|min:12|different:currentPassword')]
    public string $password = '';

    #[Validate('required|string|same:password')]
    public string $passwordConfirmation = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    /**
     * The number on the account comes before the password.
     *
     * A member hired with a number on their account owes the code step first, and this
     * screen is not it: they are sent to the flow that carries all three steps rather
     * than left on a form that would refuse the change.
     */
    public function mount(AccountOnboarding $onboarding): void
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof User && $onboarding->owesPhone($user)) {
            $this->redirect(route('onboarding'));
        }
    }

    public function save(): void
    {
        if (! $this->claimOnce('change-password')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate();

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        if ($user->password === null || Hash::check($this->currentPassword, (string) $user->password) === false) {
            $this->refusal = __('app.password_change.invalid');

            return;
        }

        $user->forceFill([
            'password' => Hash::make($this->password),
            'password_change_required' => false,
        ])->save();

        // A bearer token issued under the temporary password is a token somebody else
        // may hold. The browser session the member is using is a session, not a token,
        // and it stays: this screen would otherwise sign them out of their own change.
        DB::table('personal_access_tokens')->where('tokenable_id', (string) $user->id)->delete();

        $this->currentPassword = '';
        $this->password = '';
        $this->passwordConfirmation = '';

        $this->notice = __('app.password_change.changed');
    }

    public function render(): mixed
    {
        return view('livewire.change-password');
    }
}
