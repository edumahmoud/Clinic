@php
    $identity = \App\Support\Branding::signInIdentity();
    $logo = $identity['url'];
    $position = $identity['position'];
    // A centre with no logo still shows its name, in the same place the logo would sit.
    $above = $position !== 'inside_card' && ($logo !== null || $identity['name'] !== null);
@endphp


<div class="signin">
    {{-- The rules stay inside the root element: Livewire puts the component on the first
         root node of the view, and a style tag there would become the component and
         leave the form outside it, with no live directives at all. --}}
    <style>
        /* The approved sign-in: the centre's identity above one card, the form inside it.
           Measured, not guessed: a 420px card, 36px of padding, 48px controls, 16px
           radius and a shadow soft enough to read as a page rather than a dialog. */
        .signin { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center;
                  background: #faf8f6; padding: 32px 24px; }
        .signin-above { display: flex; flex-direction: column; align-items: center; gap: 12px; margin-bottom: 24px; max-width: 420px; }
        .signin-above.is-right { align-self: center; align-items: flex-end; width: 100%; }
        .signin-above.is-left { align-self: center; align-items: flex-start; width: 100%; }
        .signin-name { font-size: 19px; font-weight: 700; letter-spacing: -.2px; color: #1b1b1f; }
        .signin-kind { font-size: 12.5px; color: #8a8681; margin-top: -6px; }
        .signin-card { width: 100%; max-width: 420px; background: #fff; border-radius: 16px; padding: 36px;
                       box-shadow: 0 18px 48px rgba(20,16,14,.08), 0 2px 6px rgba(20,16,14,.04); }
        .signin-logo { display: block; height: auto; width: auto; }
        .logo-sm { max-height: 34px; max-width: 130px; }
        .logo-md { max-height: 46px; max-width: 180px; }
        .logo-lg { max-height: 56px; max-width: 240px; }
        .signin-inside { display: flex; flex-direction: column; align-items: flex-start; gap: 10px; margin-bottom: 22px; }
        .signin-title { font-size: 24px; font-weight: 800; letter-spacing: -.4px; color: #1b1b1f; margin-bottom: 24px; }
        .signin .field { margin-bottom: 16px; }
        .signin .field label { display: block; font-size: 13px; font-weight: 500; color: #6c6a70; margin-bottom: 8px; }
        .signin .field input { width: 100%; height: 48px; border: 1px solid #e3e0dd; border-radius: 10px; padding: 0 14px;
                              font: inherit; font-size: 15px; background: #fcfbfa; }
        .signin .field input:focus { outline: none; border-color: #1b1b1f; background: #fff; box-shadow: 0 0 0 3px rgba(27,27,31,.10); }
        .signin .field.has-error input { border-color: #b3261e; background: #fdf4f3; }
        .signin .field.has-error input:focus { border-color: #b3261e; box-shadow: 0 0 0 3px rgba(179,38,30,.14); }
        .signin .error { display: block; color: #b3261e; font-size: 12.5px; margin-top: 6px; }
        .signin-submit { width: 100%; height: 48px; border: 0; border-radius: 10px; background: var(--brand); color: #fff;
                         font: inherit; font-size: 16px; font-weight: 600; cursor: pointer; margin-top: 8px; }
        .signin-submit:hover { background: #b03c29; }
        .signin-forgot { display: block; margin-top: 16px; text-align: center; font-size: 13px; color: #8a8681; text-decoration: none; }
        .signin-forgot:hover { color: var(--brand); }
        .signin-hint { margin-top: 20px; padding-top: 16px; border-top: 1px solid #f0edeb; color: #8a8681; font-size: 12.5px; line-height: 1.8; }
        @media (max-width: 700px) {
            .signin { padding: 24px 20px; justify-content: flex-start; background: #faf8f6; }
            .signin-card { max-width: 100%; padding: 24px 20px; border-radius: 16px; }
            .signin-title { font-size: 22px; margin-bottom: 20px; }
            .signin-above { margin-bottom: 20px; }
        }
    </style>
    @if ($above)
        <div class="signin-above {{ $position === 'top_right' ? 'is-right' : ($position === 'top_left' ? 'is-left' : '') }}">
            @if ($logo !== null)
                <img class="signin-logo logo-{{ $identity['size'] }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
            @endif
            @if ($identity['name'] !== null)
                <span class="signin-name">{{ $identity['name'] }}</span>
                <span class="signin-kind">{{ __('app.auth.system_kind') }}</span>
            @endif
        </div>
    @endif

    <form class="signin-card" wire:submit="signIn" novalidate>
        @if ($position === 'inside_card' && ($logo !== null || $identity['name'] !== null))
            <div class="signin-inside">
                @if ($logo !== null)
                    <img class="signin-logo logo-{{ $identity['size'] }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
                @endif
                @if ($identity['name'] !== null)
                    <span class="signin-name">{{ $identity['name'] }}</span>
                @endif
            </div>
        @endif

        <div class="signin-title">{{ __('app.sign_in') }}</div>

        <div class="field @error('email') has-error @enderror">
            <label for="email">{{ __('app.email') }}</label>
            <input id="email" type="email" dir="ltr" wire:model="email" autocomplete="username" autofocus
                   @error('email') aria-invalid="true" @enderror>
            @error('email') <span class="error">{{ $message }}</span> @enderror
        </div>

        <div class="field @error('password') has-error @enderror">
            <label for="password">{{ __('app.password') }}</label>
            <input id="password" type="password" dir="ltr" wire:model="password" autocomplete="current-password"
                   @error('password') aria-invalid="true" @enderror>
            @error('password') <span class="error">{{ $message }}</span> @enderror
        </div>

        <button data-guard class="signin-submit" type="submit" wire:loading.attr="disabled" wire:target="signIn">
            {{ __('app.sign_in') }}
        </button>

        <a class="signin-forgot" href="#" onclick="return false;">{{ __('app.auth.forgot') }}</a>

        <p class="signin-hint">{{ __('app.auth.first_sign_in_hint') }}</p>
    </form>
</div>
