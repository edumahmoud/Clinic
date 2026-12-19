<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.record.title')"
        :sub="$label ?? $appointment"
    >
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        @if ($record !== null)
            <div class="card">
                <div class="card-head"><h2>{{ __('app.record.title') }}</h2></div>
                <div class="card-body">
                    <div class="stack">
                        @foreach ($record['records'] as $entry)
                            <dl class="record" wire:key="record-{{ $entry['id'] }}">
                                <dt>{{ __('app.record.written_at') }}</dt>
                                <dd class="num">{{ \Carbon\CarbonImmutable::parse((string) $entry['created_at'], 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d H:i') }}</dd>
                                <dt>{{ __('app.record.diagnosis') }}</dt>
                                <dd>{{ $entry['diagnosis'] ?? '—' }}</dd>
                                <dt>{{ __('app.record.notes') }}</dt>
                                <dd>{{ $entry['notes'] ?? '—' }}</dd>
                            </dl>
                        @endforeach
                    </div>
                </div>
            </div>
        @endif

        @if ($gateOpen && $record === null && $refusal === null)
            <div class="card">
                <div class="card-head"><h2>{{ __('app.record.write') }}</h2></div>
                <form class="card-body" wire:submit="save" novalidate>
                    <div class="form-grid">
                        <div class="field span-2 @error('diagnosis') has-error @enderror">
                            <label for="diagnosis">{{ __('app.record.diagnosis') }}</label>
                            <input id="diagnosis" type="text" wire:model="diagnosis">
                            @error('diagnosis') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field span-2 @error('notes') has-error @enderror">
                            <label for="notes">{{ __('app.record.notes') }}</label>
                            <input id="notes" type="text" wire:model="notes">
                            @error('notes') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="form-actions">
                        <button class="btn btn-primary" type="submit" wire:loading.attr="disabled">{{ __('app.record.write') }}</button>
                    </div>
                </form>
            </div>
        @endif
    </x-shell>
</div>
