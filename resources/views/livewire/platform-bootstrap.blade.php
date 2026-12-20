<div class="auth">
    <div class="auth-form">
        <form class="auth-card" wire:submit="create" novalidate>
            <div class="brand">
                <img class="brand-logo" src="{{ \App\Support\Branding::logoUrl() }}"
                     alt="{{ __('app.name') }}">
                <span class="brand-name">{{ __('app.name') }}</span>
            </div>

            <div>
                <h1>{{ __('app.platform_bootstrap.title') }}</h1>
                <p class="sub">{{ __('app.platform_bootstrap.hint') }}</p>
            </div>

            @if ($refusal !== null)
                <p class="alert" role="alert">{{ $refusal }}</p>
            @endif

            <div class="field @error('name') has-error @enderror">
                <label for="name">{{ __('app.admin.name') }}</label>
                <input id="name" type="text" wire:model="name" autocomplete="name" autofocus>
                @error('name') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('email') has-error @enderror">
                <label for="email">{{ __('app.email') }}</label>
                <input id="email" type="email" dir="ltr" wire:model="email" autocomplete="username">
                @error('email') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('password') has-error @enderror">
                <label for="password">{{ __('app.password') }}</label>
                <input id="password" type="password" dir="ltr" wire:model="password" autocomplete="new-password">
                @error('password') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="field @error('passwordConfirmation') has-error @enderror">
                <label for="passwordConfirmation">{{ __('app.password_confirmation') }}</label>
                <input id="passwordConfirmation" type="password" dir="ltr" wire:model="passwordConfirmation" autocomplete="new-password">
                @error('passwordConfirmation') <span class="error">{{ $message }}</span> @enderror
            </div>

            <button class="btn btn-primary" type="submit" data-guard wire:target="create" wire:loading.attr="disabled">
                {{ __('app.platform_bootstrap.create') }}
            </button>

            <p class="auth-foot">{{ __('app.platform_bootstrap.once') }}</p>
        </form>
    </div>
</div>
