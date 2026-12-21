<div>
    <div style="max-width:560px;margin:48px auto;padding:0 16px;">
        <div class="card">
            <div class="card-head">
                <h2>{{ __('app.first_sign_in.title') }}</h2>
            </div>
            <div class="card-body">
                <p class="muted small">{{ __('app.first_sign_in.hint') }}</p>

                @if ($notice !== null)
                    <p class="notice" role="status">{{ $notice }}</p>
                @endif

                @if ($refusal !== null)
                    <p class="alert" role="alert">{{ $refusal }}</p>
                @endif

                @if ($step === 'phone')
                    <div class="field @error('phone') has-error @enderror">
                        <label for="onboardingPhone">{{ __('app.first_sign_in.phone') }}</label>
                        <input id="onboardingPhone" type="tel" dir="ltr" inputmode="tel"
                               wire:model="phone" autocomplete="tel">
                        @error('phone') <span class="error">{{ $message }}</span> @enderror
                    </div>

                    <div class="inline-form">
                        <button data-guard wire:target="sendCode" class="btn btn-primary" type="button" wire:click="sendCode" wire:loading.attr="disabled">{{ __('app.first_sign_in.send_code') }}</button>
                    </div>
                @endif

                @if ($step === 'code')
                    <form wire:submit="confirmCode" novalidate>
                        <div class="field @error('code') has-error @enderror">
                            <label for="onboardingCode">{{ __('app.first_sign_in.code') }}</label>
                            <input id="onboardingCode" type="text" dir="ltr" inputmode="numeric" wire:model="code" autocomplete="one-time-code">
                            @error('code') <span class="error">{{ $message }}</span> @enderror
                        </div>

                        @if ($demoCode !== null)
                            <p class="muted small">{{ __('app.first_sign_in.demo_code') }} <strong dir="ltr">{{ $demoCode }}</strong></p>
                        @endif

                        <div class="inline-form">
                            <button data-guard wire:target="confirmCode" class="btn btn-primary" type="submit" wire:loading.attr="disabled">{{ __('app.first_sign_in.confirm') }}</button>
                            <button type="button" class="btn btn-secondary" wire:click="sendCode" wire:loading.attr="disabled">{{ __('app.first_sign_in.resend') }}</button>
                        </div>
                    </form>
                @endif

                @if ($step === 'password')
                    <form wire:submit="savePassword" novalidate>
                        <div class="field @error('password') has-error @enderror">
                            <label for="onboardingPassword">{{ __('app.first_sign_in.new_password') }}</label>
                            <input id="onboardingPassword" type="password" dir="ltr" wire:model="password" autocomplete="new-password">
                            @error('password') <span class="error">{{ $message }}</span> @enderror
                        </div>

                        <div class="field @error('passwordConfirmation') has-error @enderror">
                            <label for="onboardingPasswordConfirmation">{{ __('app.first_sign_in.confirm_password') }}</label>
                            <input id="onboardingPasswordConfirmation" type="password" dir="ltr" wire:model="passwordConfirmation" autocomplete="new-password">
                            @error('passwordConfirmation') <span class="error">{{ $message }}</span> @enderror
                        </div>

                        <div class="inline-form">
                            <button data-guard wire:target="savePassword" class="btn btn-primary" type="submit" wire:loading.attr="disabled">{{ __('app.first_sign_in.save') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</div>
