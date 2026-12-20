<div>
    <x-shell :heading="__('app.account.title')" :sub="__('app.account.hint')">
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="split">
            <div class="stack">
                {{-- Who this account is: the name the header carries and the picture
                     beside it. --}}
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.account.identity') }}</h2></div>
                    <div class="card-body">
                        <p class="muted small">{{ __('app.account.name_hint') }}</p>

                        <form wire:submit="saveName" class="row" style="align-items:flex-end;gap:12px;">
                            <div class="field @error('name') has-error @enderror" style="flex:1 1 240px;">
                                <label for="account-name">{{ __('app.account.name') }}</label>
                                <input id="account-name" type="text" wire:model="name" autocomplete="name">
                                @error('name') <span class="error">{{ $message }}</span> @enderror
                            </div>
                            <button data-guard wire:target="saveName" type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
                        </form>

                        <hr class="rule">

                        <form wire:submit="savePhoto" class="row" style="align-items:flex-end;gap:12px;">
                            <label class="file-field" for="account-photo" style="flex:1 1 240px;">
                                <input class="file-input" id="account-photo" type="file" wire:model="photo" accept="image/*">
                                <span class="file-mark" aria-hidden="true">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 16V4" /><path d="M7 9l5-5 5 5" />
                                        <path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" />
                                    </svg>
                                </span>
                                <span class="file-text">
                                    <strong>{{ __('app.account.choose_photo') }}</strong>
                                    @php($photoName = $photo instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile ? $photo->getClientOriginalName() : null)
                                    <small>{{ $photoName ?? __('app.account.no_photo') }}</small>
                                </span>
                            </label>
                            <button data-guard wire:target="savePhoto" type="submit" class="btn btn-primary">{{ __('app.account.save_photo') }}</button>
                        </form>
                        @error('photo') <span class="error">{{ $message }}</span> @enderror

                        @if ($photoUrl !== null)
                            <div class="row" style="align-items:center;gap:12px;margin-top:12px;">
                                <img class="avatar avatar-photo" src="{{ $photoUrl }}" alt="{{ __('app.account.photo') }}">
                                <button type="button" class="btn btn-ghost btn-sm" wire:click="removePhoto"
                                        data-guard wire:target="removePhoto">{{ __('app.account.remove_photo') }}</button>
                            </div>
                        @endif
                    </div>
                </div>

                {{-- The password: the current one proves the change is the person's own. --}}
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.account.password') }}</h2></div>
                    <div class="card-body">
                        <p class="muted small">{{ __('app.password_change.hint') }}</p>

                        <form wire:submit="savePassword" novalidate>
                            <div class="field @error('currentPassword') has-error @enderror">
                                <label for="account-current">{{ __('app.password_change.current') }}</label>
                                <input id="account-current" type="password" dir="ltr" wire:model="currentPassword" autocomplete="current-password">
                                @error('currentPassword') <span class="error">{{ $message }}</span> @enderror
                            </div>

                            <div class="field @error('password') has-error @enderror">
                                <label for="account-password">{{ __('app.password_change.new') }}</label>
                                <input id="account-password" type="password" dir="ltr" wire:model="password" autocomplete="new-password">
                                @error('password') <span class="error">{{ $message }}</span> @enderror
                            </div>

                            <div class="field @error('passwordConfirmation') has-error @enderror">
                                <label for="account-password-confirm">{{ __('app.password_change.confirm') }}</label>
                                <input id="account-password-confirm" type="password" dir="ltr" wire:model="passwordConfirmation" autocomplete="new-password">
                                @error('passwordConfirmation') <span class="error">{{ $message }}</span> @enderror
                            </div>

                            <button data-guard wire:target="savePassword" type="submit" class="btn btn-primary">{{ __('app.password_change.save') }}</button>
                        </form>
                    </div>
                </div>
            </div>

            <aside class="stack">
                {{-- The language the screens speak. --}}
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.account.language') }}</h2></div>
                    <div class="card-body">
                        <p class="muted small">{{ __('app.account.language_hint') }}</p>

                        <div class="row wrap" style="gap:8px;">
                            @foreach ($locales as $code)
                                <button type="button" @class(['chip chip-pick', 'is-on' => $locale === $code])
                                        wire:click="saveLanguage('{{ $code }}')"
                                        data-guard wire:target="saveLanguage">
                                    {{ __('app.languages.'.$code) }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                </div>

                {{-- The look: the theme and the colour the screens are drawn in. --}}
                <div class="card">
                    <div class="card-head"><h2>{{ __('app.account.appearance') }}</h2></div>
                    <div class="card-body">
                        <p class="muted small">{{ __('app.account.appearance_hint') }}</p>

                        <form wire:submit="saveAppearance">
                            <div class="field">
                                <label>{{ __('app.account.theme') }}</label>
                                <div class="row wrap" style="gap:8px;">
                                    @foreach ($themes as $choice)
                                        <button type="button" @class(['chip chip-pick', 'is-on' => $theme === $choice])
                                                wire:click="$set('theme', '{{ $choice }}')">
                                            {{ __('app.account.theme_'.$choice) }}
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            <div class="field">
                                <label>{{ __('app.account.accent') }}</label>
                                <div class="row wrap" style="gap:8px;">
                                    @foreach ($accents as $choice)
                                        <button type="button" @class(['swatch', 'is-on' => $accent === $choice])
                                                data-accent-choice="{{ $choice }}"
                                                title="{{ __('app.account.accents.'.$choice) }}"
                                                aria-label="{{ __('app.account.accents.'.$choice) }}"
                                                wire:click="$set('accent', '{{ $choice }}')"></button>
                                    @endforeach
                                </div>
                                <small class="muted">{{ __('app.account.accents.'.$accent) }}</small>
                            </div>

                            <button data-guard wire:target="saveAppearance" type="submit" class="btn btn-primary">{{ __('app.save') }}</button>
                        </form>
                    </div>
                </div>
            </aside>
        </div>
    </x-shell>
</div>
