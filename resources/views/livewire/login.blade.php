@php
    $identity = \App\Support\Branding::signInIdentity();
    $logo = $identity['url'];
    $position = $identity['position'];
    // A centre with no logo still shows its name, in the same place the logo would sit.
    $above = $position !== 'inside_card' && ($logo !== null || $identity['name'] !== null);
    // The size the centre picked travels as a class, so the choice stays inspectable
    // even where the sign-in fixes the height.
    $sizeClass = ['small' => 'logo-sm', 'medium' => 'logo-md', 'large' => 'logo-lg'][$identity['size']] ?? 'logo-md';
@endphp

<div class="signin">
    {{-- The rules stay inside the root element: Livewire puts the component on the first
         root node of the view, and a style tag there would become the component and
         leave the form outside it, with no live directives at all. --}}
    <style>
        /* The approved sign-in, measured from the mockup: a 440px stack, a 420px card
           with 30/28 padding, 46px controls, a 48px button, and the red rule that marks
           the card's head. */
        .signin { min-height: 100vh; display: flex; align-items: center; justify-content: center;
                  background: #faf8f6; }
        .signin-stack { width: 100%; max-width: 440px; padding: 24px; }
        .signin-above { text-align: center; margin-bottom: 22px; }
        .signin-above.is-right { text-align: right; }
        .signin-above.is-left { text-align: left; }
        /* The sign-in page keeps the mockup's height whatever size the centre picked elsewhere. */
        .signin-logo { display: inline-block; width: auto; }
        .logo-sm, .logo-md, .logo-lg { height: 56px; max-width: 240px; }
        .signin-name { display: block; margin-top: 10px; font-size: 20px; font-weight: 700; letter-spacing: -.2px; color: #2a2724; }
        .signin-kind { display: block; margin-top: 4px; font-size: 12.5px; color: #8a8681; }
        .signin-card { width: 420px; margin: 0 auto; background: #fff; border-radius: 18px; padding: 30px 28px;
                       box-shadow: 0 18px 50px rgba(20,16,14,.08), 0 2px 6px rgba(20,16,14,.04); }
        .signin-inside { text-align: center; margin-bottom: 22px; }
        .signin-accent { height: 3px; width: 44px; border-radius: 3px; background: #C9452F; margin: 0 auto 18px; }
        .signin-title { font-size: 22px; font-weight: 700; line-height: 1.25; text-align: center; color: #1b1b1f; }
        .signin-sub { margin: 8px 0 24px; text-align: center; font-size: 13.5px; color: #6c6a70; }
        /* The card's own width, not the app's 320px field cap: the fields and the button
           are one column, so nothing looks shifted or half-measured. */
        .signin .field { margin-bottom: 16px; max-width: none; }
        .signin .field input { width: 100%; }
        .signin-submit { margin-top: 4px; }
        .signin-submit[disabled] { opacity: .72; cursor: progress; }
        .signin .field label { display: block; margin: 0 0 6px; font-size: 13px; color: #6c6a70; }
        .signin .field input { width: 100%; height: 46px; border: 1px solid #e3e0dd; border-radius: 10px; padding: 0 14px;
                              font: inherit; font-size: 15px; background: #fcfbfa; }
        .signin .field input:focus { outline: none; border-color: #C9452F; background: #fff; box-shadow: 0 0 0 3px rgba(201,69,47,.10); }
        .signin .field.has-error input { border-color: #b3261e; background: #fdf4f3; }
        .signin .field.has-error input:focus { border-color: #b3261e; box-shadow: 0 0 0 3px rgba(179,38,30,.14); }
        .signin .error { display: block; margin-top: 6px; font-size: 12.5px; color: #b3261e; }
        .signin-submit { width: 100%; height: 48px; border: 0; border-radius: 10px; background: #C9452F; color: #fff;
                         font: inherit; font-size: 16px; font-weight: 600; cursor: pointer; }
        .signin-submit:hover { background: #b03c29; }
        .signin-forgot { margin-top: 16px; text-align: center; font-size: 13px; line-height: 1.7; color: #6c6a70; }
        .signin-hint { margin-top: 8px; text-align: center; font-size: 12.5px; line-height: 1.7; color: #8a8681; }
        @media (max-width: 700px) {
            .signin { padding: 0 14px; }
            .signin-stack { padding: 18px; }
            .signin-card { width: 100%; max-width: 100%; padding: 24px 20px; }
            .logo-sm, .logo-md, .logo-lg { height: 46px; }
        }
    </style>
    <div class="signin-stack">
        @if ($above)
            <div class="signin-above {{ $position === 'top_right' ? 'is-right' : ($position === 'top_left' ? 'is-left' : '') }}">
                @if ($logo !== null)
                    <img class="signin-logo {{ $sizeClass }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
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
                        <img class="signin-logo {{ $sizeClass }}" src="{{ $logo }}" alt="{{ $identity['name'] ?? '' }}">
                    @endif
                    @if ($identity['name'] !== null)
                        <span class="signin-name">{{ $identity['name'] }}</span>
                    @endif
                </div>
            @endif

            <div class="signin-accent" aria-hidden="true"></div>
            <div class="signin-title">{{ __('app.sign_in') }}</div>
            <p class="signin-sub">{{ __('app.auth.sign_in_sub') }}</p>

            <div class="field @error('email') has-error @enderror">
                <label for="email">{{ __('app.email') }}</label>
                <input id="email" type="email" dir="ltr" wire:model="email" autocomplete="username"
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
                {{ __('app.auth.sign_in_action') }}
            </button>
        </form>

        <p class="signin-forgot">{{ __('app.auth.forgot') }}</p>
        <p class="signin-hint">{{ __('app.auth.first_sign_in_hint') }}</p>
    </div>
</div>
