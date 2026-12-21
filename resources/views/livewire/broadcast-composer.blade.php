<div>
    <x-shell :heading="__('app.notifications.compose_title')" :sub="__('app.notifications.compose_sub')">
        <style>
            .compose-card { background: #fff; border-radius: 14px; padding: 18px; box-shadow: 0 1px 3px rgba(20,16,14,.06); margin-bottom: 16px; }
            .compose-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 12px; }
            .compose-card .field { margin-bottom: 12px; }
            .compose-card label { display: block; font-size: 13px; color: #6c6a70; margin-bottom: 6px; }
            .compose-card input, .compose-card select, .compose-card textarea {
                width: 100%; border: 1px solid #e3e0dd; border-radius: 10px; padding: 10px 12px; font: inherit; font-size: 14px; background: #fcfbfa;
            }
            .compose-card textarea { min-height: 110px; resize: vertical; }
            .compose-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
            .compose-preview { font-size: 13.5px; color: #4a4744; }
            .log-table { width: 100%; border-collapse: collapse; background: #fff; border-radius: 14px; overflow: hidden; }
            .log-table th, .log-table td { padding: 10px 12px; font-size: 13.5px; text-align: start; border-top: 1px solid #f0edeb; }
            .log-table thead th { background: #fbf9f7; color: #6c6a70; font-weight: 500; }
            @media (max-width: 700px) { .compose-card { padding: 14px; } }
        </style>

        @if ($notice !== null)
            <p class="notice">{{ $notice }}</p>
        @endif
        @if ($refusal !== null)
            <p class="error">{{ $refusal }}</p>
        @endif

        <form class="compose-card" wire:submit="send">
            <div class="field">
                <label for="title">{{ __('app.notifications.field_title') }}</label>
                <input id="title" wire:model="title" maxlength="160">
                @error('title') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="field">
                <label for="body">{{ __('app.notifications.field_body') }}</label>
                <textarea id="body" wire:model="body"></textarea>
                @error('body') <span class="error">{{ $message }}</span> @enderror
            </div>

            <div class="compose-grid">
                <div class="field">
                    <label for="audience">{{ __('app.notifications.field_audience') }}</label>
                    <select id="audience" wire:model.live="audience">
                        @foreach ($audiences as $option)
                            <option value="{{ $option }}">{{ __('app.notifications.audiences.'.$option) }}</option>
                        @endforeach
                    </select>
                </div>

                @if ($audience === 'appointments' || $audience === 'patients' || $audience === 'all')
                    <div class="field">
                        <label for="branch">{{ __('app.notifications.field_branch') }}</label>
                        <select id="branch" wire:model="branch">
                            <option value="">{{ __('app.notifications.any') }}</option>
                            @foreach ($branches as $option)
                                <option value="{{ $option->id }}">{{ $option->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="field">
                        <label for="doctor">{{ __('app.notifications.field_doctor') }}</label>
                        <select id="doctor" wire:model="doctor">
                            <option value="">{{ __('app.notifications.any') }}</option>
                            @foreach ($doctors as $option)
                                <option value="{{ $option->id }}">{{ $option->name ?? '—' }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if ($audience === 'appointments')
                    <div class="field">
                        <label for="from">{{ __('app.notifications.field_from') }}</label>
                        <input id="from" type="date" wire:model="from">
                    </div>
                    <div class="field">
                        <label for="to">{{ __('app.notifications.field_to') }}</label>
                        <input id="to" type="date" wire:model="to">
                    </div>
                @endif
            </div>

            <div class="compose-actions">
                <button type="button" class="btn btn-secondary" wire:click="previewAudience" data-guard wire:target="previewAudience">
                    {{ __('app.notifications.preview') }}
                </button>
                <button type="submit" class="btn btn-primary" data-guard wire:target="send">
                    {{ __('app.notifications.send') }}
                </button>
                @if ($preview !== null)
                    <span class="compose-preview">{{ __('app.notifications.reaches', ['count' => \App\Support\Display::number($preview)]) }}</span>
                @endif
            </div>
        </form>

        <h2 class="section-title">{{ __('app.notifications.log_title') }}</h2>

        @if ($log === [])
            <x-ui.empty icon="○" :title="__('app.notifications.log_empty')" />
        @else
            <table class="log-table">
                <thead>
                    <tr>
                        <th>{{ __('app.notifications.log_title_col') }}</th>
                        <th>{{ __('app.notifications.log_audience') }}</th>
                        <th>{{ __('app.notifications.log_count') }}</th>
                        <th>{{ __('app.notifications.log_actor') }}</th>
                        <th>{{ __('app.notifications.log_when') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($log as $row)
                        <tr wire:key="log-{{ $row->id }}">
                            <td>{{ $row->title }}</td>
                            <td>{{ __('app.notifications.audiences.'.$row->audience) }}</td>
                            <td>{{ \App\Support\Display::number((int) $row->recipient_count) }}</td>
                            <td>{{ $row->actor ?? '—' }}</td>
                            <td>{{ \App\Support\Display::dateTime((string) $row->created_at) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </x-shell>
</div>
