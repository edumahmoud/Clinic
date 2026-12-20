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
                @if ($gateOpen && $canWrite)
                    <div class="card">
                        <div class="card-head">
                            <h2>{{ $record === null ? __('app.record.write') : __('app.record.correct') }}</h2>
                            @if ($record !== null)
                                <span class="chip">{{ __('app.record.immutable_hint') }}</span>
                            @endif
                        </div>
                        <form class="card-body" wire:submit="save" novalidate>
                            <div class="form-grid wide">
                                <div class="field @error('diagnosis') has-error @enderror">
                                    <label for="diagnosis">{{ __('app.record.diagnosis') }}</label>
                                    <textarea id="diagnosis" rows="4" wire:model="diagnosis"></textarea>
                                    @error('diagnosis') <span class="error">{{ $message }}</span> @enderror
                                </div>
                                <div class="field @error('notes') has-error @enderror">
                                    <label for="notes">{{ __('app.record.notes') }}</label>
                                    <textarea id="notes" rows="4" wire:model="notes"></textarea>
                                    @error('notes') <span class="error">{{ $message }}</span> @enderror
                                </div>
                            </div>
                            <div class="form-actions">
                                <button data-guard wire:target="save" class="btn btn-primary" type="submit" wire:loading.attr="disabled">
                                    {{ $record === null ? __('app.record.write') : __('app.record.correct') }}
                                </button>
                            </div>
                        </form>
                    </div>
                @endif

                @if ($record !== null)
                    <div class="card">
                        <div class="card-head">
                            <h2>{{ __('app.record.history') }}</h2>
                            <span class="chip">{{ \App\Support\Display::number(count($record['records'])) }}</span>
                        </div>
                        <div class="card-body">
                            <div class="stack">
                                @foreach ($record['records'] as $entry)
                                    <div class="note-entry" wire:key="record-{{ $entry['id'] }}">
                                        <div class="row" style="justify-content: space-between; align-items: center;">
                                            <strong class="num">{{ \App\Support\Display::dateTime((string) $entry['created_at']) }}</strong>
                                            @if ($entry['id'] === $currentId)
                                                <x-ui.badge variant="ok">{{ __('app.record.current') }}</x-ui.badge>
                                            @else
                                                <x-ui.badge variant="neutral">{{ __('app.record.correction') }}</x-ui.badge>
                                            @endif
                                        </div>
                                        <dl class="record">
                                            <dt>{{ __('app.record.diagnosis') }}</dt>
                                            <dd>{{ $entry['diagnosis'] ?? '—' }}</dd>
                                            <dt>{{ __('app.record.notes') }}</dt>
                                            <dd>{{ $entry['notes'] ?? '—' }}</dd>
                                        </dl>
                                    </div>
                                @endforeach
                            </div>
                        </div>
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
                            <div class="step done"><span class="bullet">١</span><div><p class="label">{{ __('app.desk.step.check-in') }}</p></div></div>
                            <div class="step done"><span class="bullet">٢</span><div><p class="label">{{ __('app.desk.step.start') }}</p></div></div>
                            <div class="step {{ $record === null ? 'now' : 'done' }}"><span class="bullet">٣</span><div><p class="label">{{ __('app.desk.step.record') }}</p><p class="note">{{ $record === null ? __('app.desk.waiting_record_reason') : __('app.record.saved') }}</p></div></div>
                            <div class="step pending"><span class="bullet">٤</span><div><p class="label">{{ __('app.desk.step.complete') }}</p></div></div>
                        </div>
                    </div>
                </div>
            </aside>
        </div>
    </x-shell>
</div>
