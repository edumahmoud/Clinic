<div class="auth">
    <div class="auth-form">
        <form class="auth-card" wire:submit="submit" novalidate>
            <div class="brand">
                <span class="brand-mark">{{ mb_substr(__('app.name'), 0, 1) }}</span>
                <span class="brand-name">{{ __('app.name') }}</span>
            </div>

            <div>
                <h1>{{ __('app.patient.login_title') }}</h1>
                <p class="sub">{{ __('app.patient.login_hint') }}</p>
            </div>

            @if ($refusal !== null)
                <p class="alert" role="alert">{{ $refusal }}</p>
                @if ($codeSent)
                    <button type="button" class="btn btn-secondary" data-guard
                            wire:target="send" wire:click="send" wire:loading.attr="disabled">
                        {{ __('app.patient.send_again') }}
                    </button>
                @endif
            @endif

            <div class="field @error('phone') has-error @enderror">
                <label for="phone">{{ __('app.patient.phone') }}</label>
                <input id="phone" type="tel" dir="ltr" wire:model="phone" autocomplete="tel" @disabled($codeSent)>
                @error('phone') <span class="error">{{ $message }}</span> @enderror
            </div>

            @if ($codeSent)
                <div class="field @error('code') has-error @enderror">
                    <label for="code">{{ __('app.patient.code') }}</label>
                    <input id="code" type="text" dir="ltr" inputmode="numeric" maxlength="4" wire:model="code" autofocus>
                    @error('code') <span class="error">{{ $message }}</span> @enderror
                    <span class="hint">{{ __('app.patient.code_hint') }}</span>
                </div>

                @if ($devCode !== null)
                    <p class="gate">{{ __('app.patient.dev_code') }}: <strong class="num" dir="ltr">{{ $devCode }}</strong></p>
                @endif
            @endif

            <button data-guard wire:target="submit" class="btn btn-primary" type="submit" wire:loading.attr="disabled">
                {{ $codeSent ? __('app.patient.verify') : __('app.patient.send_code') }}
            </button>

            <p class="auth-foot">{{ __('app.patient.login_foot') }}</p>
        </form>
    </div>

    <aside class="auth-panel">
        <div class="brand">
            <span class="brand-mark">{{ mb_substr(__('app.name'), 0, 1) }}</span>
            <span class="brand-name">{{ __('app.name') }}</span>
        </div>
        <div>
            <p class="pitch">{{ __('app.patient.pitch') }}</p>
            <ul>
                <li>— {{ __('app.patient.point_1') }}</li>
                <li>— {{ __('app.patient.point_2') }}</li>
                <li>— {{ __('app.patient.point_3') }}</li>
            </ul>
        </div>
        <p style="color:rgba(255,255,255,.85);font-size:13px;">{{ config('clinic.name') }}</p>
    </aside>
</div>
