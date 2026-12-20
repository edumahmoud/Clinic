@php
    $identity = \App\Support\Branding::signInIdentity();
    $logo = $identity['url'];
    $position = $identity['position'];
    $above = $logo !== null && $position !== 'inside_card';
@endphp

<style>
    .signin { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center;
              background: #f6f4f2; padding: 24px; }
    .signin-above { display: flex; flex-direction: column; align-items: center; gap: 10px; margin-bottom: 18px; }
    .signin-above.is-right { align-self: flex-end; align-items: flex-end; }
    .signin-above.is-left { align-self: flex-start; align-items: flex-start; }
    .signin-card { width: 100%; max-width: 460px; background: #fff; border-radius: 18px;
                   box-shadow: 0 18px 50px rgba(20,16,14,.08), 0 2px 6px rgba(20,16,14,.04); overflow: hidden; }
    .signin-top { padding: 26px 30px 0; }
    .signin-top .signin-name { margin-top: 12px; font-size: 18px; font-weight: 700; color: #1b1b1f; }
    .signin-body { padding: 22px 30px 30px; }
    .signin-title { font-size: 20px; font-weight: 700; margin-bottom: 18px; color: #1b1b1f; }
    .signin-logo { display: block; height: auto; width: auto; }
    .logo-sm .signin-logo, .signin-logo.logo-sm { max-height: 34px; max-width: 130px; }
    .logo-md .signin-logo, .signin-logo.logo-md { max-height: 46px; max-width: 180px; }
    .logo-lg .signin-logo, .signin-logo.logo-lg { max-height: 62px; max-width: 240px; }
    .signin .field { margin-bottom: 16px; }
    .signin .field label { display: block; font-size: 13px; color: #6c6a70; margin-bottom: 6px; }
    .signin .field input { width: 100%; height: 46px; border: 1px solid #e3e0dd; border-radius: 10px; padding: 0 14px;
                          font: inherit; font-size: 15px; background: #fcfbfa; }
    .signin .field input:focus { outline: none; border-color: var(--brand); background: #fff; box-shadow: 0 0 0 3px rgba(201,69,47,.10); }
    .signin .field.has-error input { border-color: #b3261e; }
    .signin .error { display: block; color: #b3261e; font-size: 12.5px; margin-top: 6px; }
    .signin-submit { width: 100%; height: 48px; border: 0; border-radius: 10px; background: var(--brand); color: #fff;
                     font: inherit; font-size: 16px; font-weight: 600; cursor: pointer; }
    .signin-submit:hover { background: #b03c29; }
    .signin-hint { margin-top: 16px; display: flex; gap: 8px; align-items: flex-start; color: #6c6a70; font-size: 13px; line-height: 1.7; }
    .signin-hint .dot { width: 6px; height: 6px; border-radius: 50%; background: var(--brand); margin-top: 8px; flex: 0 0 auto; }
    .signin-foot { margin-top: 14px; text-align: center; color: #6c6a70; font-size: 13px; }
    @media (max-width: 700px) {
        .signin { padding: 0; background: #fff; justify-content: flex-start; }
        .signin-card { max-width: 100%; border-radius: 0; box-shadow: none; }
        .signin-top { padding-top: 34px; }
        .signin-body { padding: 20px 20px 28px; }
        .signin-above { margin: 24px 20px 4px; }
    }
</style>

<div class="signin">
    @if ($above)
        <div class="signin-above {{ $position === 'top_right' ? 'is-right' : ($position === 'top_left' ? 'is-left' : '') }}">
            <img class="signin-logo logo-{{ $identity['size'] }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
            @if ($identity['name'] !== null)
                <span class="signin-name">{{ $identity['name'] }}</span>
            @endif
        </div>
    @endif

    <form class="signin-card" wire:submit="signIn" novalidate>
        <div class="signin-top">
            @if ($logo !== null && $position === 'inside_card')
                <img class="signin-logo logo-{{ $identity['size'] }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
            @endif
            @if ($identity['name'] !== null)
                <div class="signin-name">{{ $identity['name'] }}</div>
            @endif
        </div>

        <div class="signin-body">
            <div class="signin-title">{{ __('app.sign_in') }}</div>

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

            <button data-guard class="signin-submit" type="submit" wire:loading.attr="disabled" wire:target="signIn">
                {{ __('app.sign_in') }}
            </button>

            <div class="signin-hint">
                <span class="dot"></span>
                <span>{{ __('app.auth.first_sign_in_hint') }}</span>
            </div>

            <p class="signin-foot">{{ __('app.auth.need_account') }}</p>
        </div>
    </form>
</div>
