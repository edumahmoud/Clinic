<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Auth\AccountOnboarding;
use App\Auth\PatientCodeDispatcher;
use App\Auth\PatientLogin;
use App\Auth\PatientLoginRefused;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Throwable;

/**
 * The first sign-in of an account the clinic made: the number, the code, the password.
 *
 * The order lives on the server, and this screen only draws the step the account owes.
 * Each action re-reads the account and refuses the step that is out of turn, so a
 * browser that is walked to the password step with its number unproved is sent back to
 * the number instead of choosing a password for an account it does not hold.
 */
#[Layout('components.layouts.app')]
final class FirstSignIn extends Component
{
    use GuardsRepeatedSubmission;

    public string $step = AccountOnboarding::PHONE;

    public string $phone = '';

    public string $code = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public ?string $demoCode = null;

    public function mount(AccountOnboarding $onboarding): void
    {
        $user = $this->user();

        if ($onboarding->nextStep($user) === null) {
            $this->redirect(route('app.home'));

            return;
        }

        $this->phone = (string) $user->phone;
        $this->step = $this->owesNumber($user, $onboarding) ? AccountOnboarding::PHONE : AccountOnboarding::PASSWORD;
    }

    public function sendCode(PatientLogin $login, AccountOnboarding $onboarding): void
    {
        if (! $this->claimOnce('first-sign-in-code')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $user = $this->user();

        if (! $this->owesNumber($user, $onboarding)) {
            $this->step = AccountOnboarding::PASSWORD;

            return;
        }

        // The account was made by the clinic, so the number on it may be nobody's yet:
        // the person it belongs to is the one who types it, and it is kept only once it
        // has answered a code.
        $this->validate(['phone' => ['required', 'string', 'max:20']]);

        $number = $login->normalize($this->phone);

        if ($number === null) {
            $this->refusal = __('app.first_sign_in.phone_invalid');

            return;
        }

        if (User::query()->where('phone', $number)->where('id', '!=', (string) $user->id)->exists()) {
            $this->refusal = __('app.first_sign_in.phone_taken');

            return;
        }

        if ((string) $user->phone !== $number) {
            $user->forceFill(['phone' => $number, 'phone_verified_at' => null])->save();
        }

        $this->phone = $number;

        try {
            $issued = $login->issueOnboarding($user);
        } catch (PatientLoginRefused) {
            $this->refusal = __('app.first_sign_in.too_soon');

            return;
        }

        $delivery = $this->sendNow($issued['delivery_id']);

        $this->demoCode = $login->demoCodeFor($issued, $this->phone);
        $this->step = AccountOnboarding::CODE;
        $this->notice = $delivery === 'sent'
            ? __('app.first_sign_in.code_sent')
            : __('app.first_sign_in.code_failed');
    }

    public function confirmCode(PatientLogin $login, AccountOnboarding $onboarding): void
    {
        if (! $this->claimOnce('first-sign-in-verify')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate(['code' => ['required', 'string', 'max:8']]);

        $user = $this->user();

        if (! $this->owesNumber($user, $onboarding)) {
            $this->step = AccountOnboarding::PASSWORD;

            return;
        }

        if (! $login->verifyOnboarding($user, $this->code)) {
            $this->refusal = __('app.first_sign_in.code_invalid');

            return;
        }

        $this->code = '';
        $this->step = AccountOnboarding::PASSWORD;
        $this->notice = __('app.first_sign_in.phone_confirmed');
    }

    public function savePassword(AccountOnboarding $onboarding): void
    {
        if (! $this->claimOnce('first-sign-in-password')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $user = $this->user();

        // The guard hands back the instance this session loaded, which still holds the
        // number as unproved even after the code step wrote the proof. Read the row.
        $user->refresh();

        // The step this screen may not skip, enforced here rather than in the markup.
        if ($this->owesNumber($user, $onboarding)) {
            $this->step = AccountOnboarding::PHONE;
            $this->refusal = __('app.first_sign_in.phone_first');

            return;
        }

        $this->validate([
            'password' => ['required', 'string', 'min:12'],
            'passwordConfirmation' => ['required', 'string', 'same:password'],
        ]);

        $onboarding->complete($user, $this->password);

        $this->password = '';
        $this->passwordConfirmation = '';

        $this->redirect(route('app.home'));
    }

    public function render(): mixed
    {
        return view('livewire.first-sign-in');
    }

    /**
     * Whether this screen owes the number before the code.
     *
     * The clinic makes the account, so a member may arrive with no number at all: on the
     * web the first sign-in asks for it, because a number that answers a code is what
     * proves the person holding the account is the person who was hired. The app's own
     * contract is unchanged: this is the web's step, not a new rule on the account.
     */
    private function owesNumber(User $user, AccountOnboarding $onboarding): bool
    {
        if ($onboarding->owesPhone($user)) {
            return true;
        }

        if ((string) $user->phone !== '') {
            return false;
        }

        $userId = (string) $user->id;

        return DB::table('provider_memberships')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->exists()
            || DB::table('platform_role_assignments')
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->exists();
    }

    private function user(): User
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /** The code goes out inside this request: the holder is looking at their phone. */
    private function sendNow(?string $id): string
    {
        if ($id === null || $id === '') {
            return 'unknown';
        }

        try {
            return app(PatientCodeDispatcher::class)
                ->sendNow(PatientCodeDispatcher::SIGN_IN, $id)['status'];
        } catch (Throwable) {
            return 'failed';
        }
    }
}
