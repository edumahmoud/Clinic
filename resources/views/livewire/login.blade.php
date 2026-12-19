<div class="auth">
    <div class="auth-form">
        <form class="auth-card" wire:submit="signIn" novalidate>
            <div class="brand">
                <img class="brand-logo" src="{{ \App\Support\Branding::logoUrl() }}"
                     alt="{{ __('app.name') }}">
                <span class="brand-name">{{ __('app.name') }}</span>
            </div>

            <div>
                <h1>{{ __('app.sign_in') }}</h1>
                <p class="sub">{{ __('app.sign_in_hint') }}</p>
            </div>

            <div class="field @error('email') has-error @enderror">
                <label for="email">{{ __('app.email') }}</label>
                <input id="email" type="email" dir="ltr" wire:model="email" autocomplete="username" autofocus>
                @error('email') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('password') has-error @enderror">
                <label for="password">{{ __('app.password') }}</label>
                <input id="password" type="password" dir="ltr" wire:model="password" autocomplete="current-password">
                @error('password') <span class="error">{{ $message }}</span> @enderror
            </div>

            <button data-guard wire:target="signIn" class="btn btn-primary" type="submit" wire:loading.attr="disabled" wire:target="signIn">
                {{ __('app.sign_in') }}
            </button>

            <p class="auth-foot">{{ __('app.auth.need_account') }}</p>
            <p class="auth-foot">{{ __('app.auth.record_note') }}</p>
        </form>
    </div>

    <aside class="auth-panel">
        <div class="brand">
            <span class="brand-mark">{{ mb_substr(__('app.name'), 0, 1) }}</span>
            <span class="brand-name">{{ __('app.name') }}</span>
        </div>

        <div>
            <p class="pitch">{{ __('app.auth.pitch') }}</p>
            <ul>
                <li>— {{ __('app.auth.point_1') }}</li>
                <li>— {{ __('app.auth.point_2') }}</li>
                <li>— {{ __('app.auth.point_3') }}</li>
            </ul>
        </div>

        <p style="color:rgba(255,255,255,.85);font-size:13px;">{{ __('app.auth.record_note') }}</p>
    </aside>
</div>
