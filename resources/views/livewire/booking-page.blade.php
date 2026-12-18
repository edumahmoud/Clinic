<div>
    <div class="card">
        <h1>{{ __('app.booking.title') }}</h1>
        <p class="muted">{{ __('app.booking.hint') }}</p>

        @if ($notice)
            <p class="badge" role="status">{{ $notice }} @if ($reference) {{ $reference }} @endif</p>
        @endif

        @if ($refusal)
            <p class="error" role="alert">{{ $refusal }}</p>
        @endif

        @if ($offerings === [])
            <p class="empty">{{ __('app.booking.empty') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.booking.service') }}</th>
                        <th>{{ __('app.desk.doctor') }}</th>
                        <th>{{ __('app.desk.branch') }}</th>
                        <th>{{ __('app.admin.duration') }}</th>
                        <th>{{ __('app.booking.price') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($offerings as $offering)
                        <tr wire:key="offering-{{ $offering['id'] }}">
                            <td>{{ app()->getLocale() === 'ar' ? $offering['service_ar'] : $offering['service_en'] }}</td>
                            <td>{{ $offering['doctor'] }}</td>
                            <td>{{ $offering['branch'] }}</td>
                            <td>{{ $offering['duration'] }}</td>
                            <td>{{ $offering['price'] }} {{ $offering['currency'] }}</td>
                            <td>
                                <button type="button" wire:click="selectOffering('{{ $offering['id'] }}')" wire:loading.attr="disabled">
                                    {{ __('app.booking.show_times') }}
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($offeringId !== null)
        <div class="card">
            <h2>{{ __('app.booking.times') }}</h2>

            @if ($slots === [])
                <p class="empty">{{ __('app.booking.no_times') }}</p>
            @else
                <div class="row">
                    @foreach ($slots as $slot)
                        <button
                            type="button"
                            class="secondary"
                            wire:key="slot-{{ $slot['id'] }}"
                            wire:click="book('{{ $slot['id'] }}')"
                            wire:loading.attr="disabled"
                        >{{ $slot['label'] }}</button>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
