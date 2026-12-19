<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Auth\PatientLogin as Codes;
use App\Auth\PatientLoginRefused;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * A patient signs in with their phone and a one-time code.
 *
 * No password exists for a patient account: the phone is proved once and the session
 * starts the same way the clinic screens' sessions do.
 *
 * The code is not shown here. A demo deployment with no SMS provider can show it for
 * the numbers seeded for the demo, and that decision belongs to the sign-in service:
 * this component only displays what the service was willing to hand over.
 */
#[Layout('components.layouts.guest')]
final class PatientLogin extends Component
{
    use GuardsRepeatedSubmission;

    #[Validate('required|string|max:20')]
    public string $phone = '';

    #[Validate('required|string|max:8')]
    public string $code = '';

    public bool $codeSent = false;

    /** The code a demo deployment is allowed to show. Null everywhere else. */
    public ?string $devCode = null;

    public ?string $refusal = null;

    /** One submit button, two steps: the screen decides nothing. */
    public function submit(Codes $codes): void
    {
        if ($this->codeSent) {
            $this->verify($codes);

            return;
        }

        $this->send($codes);
    }

    public function send(Codes $codes): void
    {
        if (! $this->claimOnce('code-send')) {
            return;
        }

        $this->validateOnly('phone');
        $this->refusal = null;

        $normalized = $codes->normalize($this->phone);

        if ($normalized === null) {
            $this->refusal = __('app.patient.phone_invalid');

            return;
        }

        try {
            $issued = $codes->issue($normalized);
        } catch (PatientLoginRefused $refused) {
            $this->refusal = __('app.patient.refusals.'.$refused->reason);

            return;
        }

        $this->phone = $normalized;
        $this->codeSent = true;
        $this->devCode = $codes->demoCodeFor($issued, $normalized);
    }

    public function verify(Codes $codes): void
    {
        if (! $this->claimOnce('code-verify')) {
            return;
        }

        $this->validate();
        $this->refusal = null;

        $normalized = $codes->normalize($this->phone);

        if ($normalized === null) {
            $this->refusal = __('app.patient.code_invalid');

            return;
        }

        try {
            $user = $codes->verify($normalized, $this->code);
        } catch (PatientLoginRefused $refused) {
            $this->refusal = __('app.patient.refusals.'.$refused->reason);

            return;
        }

        if ($user === null) {
            $this->refusal = __('app.patient.code_invalid');

            return;
        }

        /** @var SessionGuard $guard */
        $guard = Auth::guard('web');
        $guard->login($user);

        if (request()->hasSession()) {
            request()->session()->regenerate();
        }

        $codes->patientFor($user);

        $this->redirectRoute('patient.appointments', navigate: true);
    }

    public function render(): mixed
    {
        return view('livewire.patient.login');
    }
}
