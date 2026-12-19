<div>
    <x-shell
        :provider="$provider"
        :heading="__('app.booking.title')"
        :sub="__('app.booking.hint')"
    >
        @if ($notice !== null)
            <p class="notice" role="status">
                {{ $notice }} @if ($reference !== null) <span class="num">{{ $reference }}</span> @endif
            </p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        <div class="card">
            <div class="card-head"><h2>{{ __('app.booking.title') }}</h2></div>

            @if ($offerings === [])
                <x-ui.empty
                    icon="○"
                    :title="__('app.booking.empty')"
                    :text="__('app.booking.hint')"
                />
            @else
                <table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.booking.service') }}</th>
                            <th>{{ __('app.desk.doctor') }}</th>
                            <th>{{ __('app.desk.branch') }}</th>
                            <th>{{ __('app.admin.duration') }}</th>
                            <th>{{ __('app.booking.price') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($offerings as $offering)
                            <tr wire:key="offering-{{ $offering['id'] }}">
                                <td>{{ $offering['service_name'] ?? $offering['service_ar'] ?? '—' }}</td>
                                <td>{{ $offering['doctor_name'] ?? $offering['doctor'] ?? '—' }}</td>
                                <td>{{ $offering['branch_name'] ?? $offering['branch'] ?? '—' }}</td>
                                <td class="num">{{ $offering['duration'] ?? '—' }}</td>
                                <td class="money">{{ $offering['price'] ?? '—' }}</td>
                                <td class="cell-actions">
                                    <button
                                        type="button"
                                        class="btn btn-primary btn-sm"
                                        wire:click="selectOffering('{{ $offering['id'] }}')"
                                        wire:loading.attr="disabled"
                                    >{{ __('app.booking.show_times') }}</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        @if ($offeringId !== null)
            <div class="card">
                <div class="card-head"><h2>{{ __('app.booking.times') }}</h2></div>

                @if ($slots === [])
                    <div class="card-body">
                        <p class="muted small">{{ __('app.booking.no_times') }}</p>
                    </div>
                @else
                    <div class="card-body">
                        <div class="chips">
                            @foreach ($slots as $slot)
                                <button
                                    type="button"
                                    class="chip"
                                    wire:key="slot-{{ $slot['id'] }}"
                                    wire:click="book('{{ $slot['id'] }}')"
                                    wire:loading.attr="disabled"
                                >{{ $slot['label'] ?? $slot['starts_at'] ?? $slot['id'] }}</button>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endif
    </x-shell>
</div>
