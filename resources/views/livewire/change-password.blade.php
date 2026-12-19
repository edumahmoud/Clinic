<div>
    <div style="max-width:560px;margin:48px auto;padding:0 16px;">
        <div class="card">
            <div class="card-head">
                <h2>{{ __('app.password_change.title') }}</h2>
            </div>
            <form class="card-body" wire:submit="save" novalidate>
                <p class="muted small">{{ __('app.password_change.hint') }}</p>

                @if ($notice !== null)
                    <p class="notice" role="status">{{ $notice }}</p>
                @endif

                @if ($refusal !== null)
                    <p class="alert" role="alert">{{ $refusal }}</p>
                @endif

                <div class="field @error('currentPassword') has-error @enderror">
                    <label for="currentPassword">{{ __('app.password_change.current') }}</label>
                    <input id="currentPassword" type="password" dir="ltr" wire:model="currentPassword" autocomplete="current-password">
                    @error('currentPassword') <span class="error">{{ $message }}</span> @enderror
                </div>

                <div class="field @error('password') has-error @enderror">
                    <label for="newPassword">{{ __('app.password_change.new') }}</label>
                    <input id="newPassword" type="password" dir="ltr" wire:model="password" autocomplete="new-password">
                    @error('password') <span class="error">{{ $message }}</span> @enderror
                </div>

                <div class="field @error('passwordConfirmation') has-error @enderror">
                    <label for="newPasswordConfirmation">{{ __('app.password_change.confirm') }}</label>
                    <input id="newPasswordConfirmation" type="password" dir="ltr" wire:model="passwordConfirmation" autocomplete="new-password">
                    @error('passwordConfirmation') <span class="error">{{ $message }}</span> @enderror
                </div>

                <div class="inline-form">
                    <button data-guard wire:target="save" class="btn btn-primary" type="submit" wire:loading.attr="disabled">{{ __('app.password_change.save') }}</button>
                    <a class="btn btn-secondary" href="{{ route('app.home') }}">{{ __('app.back_to_workspace') }}</a>
                </div>
            </form>
        </div>
    </div>
</div>
