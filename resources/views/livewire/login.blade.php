<div class="card">
    <h1>{{ __('app.sign_in') }}</h1>
    <p class="muted">{{ __('app.sign_in_hint') }}</p>

    <form wire:submit="signIn" novalidate>
        <label for="email">{{ __('app.email') }}</label>
        <input id="email" type="email" wire:model="email" autocomplete="username" autofocus>
        @error('email') <span class="error">{{ $message }}</span> @enderror

        <label for="password">{{ __('app.password') }}</label>
        <input id="password" type="password" wire:model="password" autocomplete="current-password">
        @error('password') <span class="error">{{ $message }}</span> @enderror

        <button type="submit" wire:loading.attr="disabled">{{ __('app.sign_in') }}</button>
    </form>
</div>
