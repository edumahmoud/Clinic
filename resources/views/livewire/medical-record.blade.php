<div>
    <div class="card">
        <h1>{{ __('app.record.title') }}</h1>
        <p class="muted">{{ $label ?? $appointment }}</p>

        @if ($notice)
            <p class="badge" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal)
            <p class="error" role="alert">{{ $refusal }}</p>
        @endif

        @if ($record !== null)
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.record.written_at') }}</th>
                        <th>{{ __('app.record.diagnosis') }}</th>
                        <th>{{ __('app.record.notes') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($record['records'] as $entry)
                        <tr wire:key="record-{{ $entry['id'] }}">
                            <td dir="ltr">{{ \Carbon\CarbonImmutable::parse((string) $entry['created_at'], 'UTC')->setTimezone('Africa/Cairo')->format('Y-m-d H:i') }}</td>
                            <td>{{ $entry['diagnosis'] ?? '—' }}</td>
                            <td>{{ $entry['notes'] ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($gateOpen && $record === null && $refusal === null)
        <div class="card">
            <h2>{{ __('app.record.write') }}</h2>

            <form wire:submit="save" novalidate>
                <label for="diagnosis">{{ __('app.record.diagnosis') }}</label>
                <input id="diagnosis" type="text" wire:model="diagnosis">
                @error('diagnosis') <span class="error">{{ $message }}</span> @enderror

                <label for="notes">{{ __('app.record.notes') }}</label>
                <input id="notes" type="text" wire:model="notes">
                @error('notes') <span class="error">{{ $message }}</span> @enderror

                <button type="submit" wire:loading.attr="disabled">{{ __('app.record.write') }}</button>
            </form>
        </div>
    @endif
</div>
