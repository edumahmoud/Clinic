<?php

declare(strict_types=1);

namespace App\Livewire\Patient;

use App\Auth\PatientLogin as Codes;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

/**
 * A patient signs in with their phone and a one-time code.
 *
 * No password exists for a patient account: the phone is proved once and the session
 * starts the same way the clinic screens' sessions do. Outside production the code is
 * shown on the screen because no SMS provider is connected yet.
 */
#[Layout('components.layouts.guest')]
final class PatientLogin extends Component
{
    #[Validate('required|string|max:20')]
    public string $phone = '';

    #[Validate('required|string|max:8')]
    public string $code = '';

    public bool $codeSent = false;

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
        $this->validateOnly('phone');
        $this->refusal = null;

        $normalized = $codes->normalize($this->phone);

        if ($normalized === null) {
            $this->refusal = __('app.patient.phone_invalid');

            return;
        }

        $issued = $codes->issue($normalized);

        $this->phone = $normalized;
        $this->codeSent = true;
        $this->devCode = app()->isProduction() ? null : $issued['code'];
    }

    public function verify(Codes $codes): void
    {
        $this->validate();
        $this->refusal = null;

        $normalized = $codes->normalize($this->phone);
        $user = $normalized === null ? null : $codes->verify($normalized, $this->code);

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
