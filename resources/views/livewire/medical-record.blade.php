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

        <div class="split">
            <div class="stack">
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
            </div>

            <aside class="stack">
                @if ($visit !== null)
                    <div class="card">
                        <div class="card-head"><h2>{{ __('app.record.visit') }}</h2></div>
                        <div class="card-body">
                            <dl class="record">
                                <dt>{{ __('app.today.patient') }}</dt>
                                <dd>{{ $visit['patient'] }}</dd>
                                <dt>{{ __('app.record.doctor') }}</dt>
                                <dd>{{ $visit['doctor'] }}</dd>
                                <dt>{{ __('app.record.branch') }}</dt>
                                <dd>{{ $visit['branch'] }}</dd>
                                <dt>{{ __('app.record.time') }}</dt>
                                <dd class="num">{{ $visit['time'] }}</dd>
                                <dt>{{ __('app.status') }}</dt>
                                <dd>{{ __('app.appointment_status.'.$visit['status']) }}</dd>
                            </dl>
                        </div>
                    </div>
                @endif

                <div class="card">
                    <div class="card-head"><h2>{{ __('app.desk.progress') }}</h2></div>
                    <div class="card-body">
                        <div class="steps">
                            <div class="step done"><span class="bullet">1</span><div><p class="label">{{ __('app.desk.step.check-in') }}</p></div></div>
                            <div class="step done"><span class="bullet">2</span><div><p class="label">{{ __('app.desk.step.start') }}</p></div></div>
                            <div class="step {{ $record === null ? 'now' : 'done' }}"><span class="bullet">3</span><div><p class="label">{{ __('app.desk.step.record') }}</p><p class="note">{{ $record === null ? __('app.desk.waiting_record_reason') : __('app.record.saved') }}</p></div></div>
                            <div class="step pending"><span class="bullet">4</span><div><p class="label">{{ __('app.desk.step.complete') }}</p></div></div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </x-shell>
</div>
