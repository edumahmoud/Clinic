<div>
    <div class="card">
        <h1>{{ __('app.admin.title') }}</h1>
        <p class="muted">{{ __('app.admin.hint') }}</p>

        @if ($notice)
            <p class="badge" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal)
            <p class="error" role="alert">{{ $refusal }}</p>
        @endif
    </div>

    <div class="card">
        <h2>{{ __('app.admin.branches') }}</h2>

        @if ($branches === [])
            <p class="empty">{{ __('app.admin.no_branches') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.admin.code') }}</th>
                        <th>{{ __('app.branch') }}</th>
                        <th>{{ __('app.admin.city') }}</th>
                        <th>{{ __('app.admin.timezone') }}</th>
                        <th>{{ __('app.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($branches as $branch)
                        <tr wire:key="branch-{{ $branch['id'] }}">
                            <td>{{ $branch['code'] }}</td>
                            <td>{{ $branch['name'] }}</td>
                            <td>{{ $branch['city'] ?? '—' }}</td>
                            <td>{{ $branch['timezone'] }}</td>
                            <td><span class="badge">{{ __('app.statuses.'.$branch['status']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>{{ __('app.admin.add_branch') }}</h2>
        <form wire:submit="addBranch" novalidate>
            <div class="row">
                <div>
                    <label for="branchCode">{{ __('app.admin.code') }}</label>
                    <input id="branchCode" type="text" wire:model="branchCode">
                    @error('branchCode') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="branchName">{{ __('app.branch') }}</label>
                    <input id="branchName" type="text" wire:model="branchName">
                    @error('branchName') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="branchCity">{{ __('app.admin.city') }}</label>
                    <input id="branchCity" type="text" wire:model="branchCity">
                </div>
                <div>
                    <label for="branchTimezone">{{ __('app.admin.timezone') }}</label>
                    <input id="branchTimezone" type="text" wire:model="branchTimezone">
                    @error('branchTimezone') <span class="error">{{ $message }}</span> @enderror
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_branch') }}</button>
        </form>
    </div>

    <div class="card">
        <h2>{{ __('app.admin.offerings') }}</h2>

        @if ($offerings === [])
            <p class="empty">{{ __('app.admin.no_offerings') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.booking.service') }}</th>
                        <th>{{ __('app.desk.doctor') }}</th>
                        <th>{{ __('app.desk.branch') }}</th>
                        <th>{{ __('app.booking.price') }}</th>
                        <th>{{ __('app.status') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($offerings as $offering)
                        <tr wire:key="offering-{{ $offering['id'] }}">
                            <td>{{ app()->getLocale() === 'ar' ? $offering['service_ar'] : $offering['service_en'] }}</td>
                            <td>{{ $offering['doctor'] }}</td>
                            <td>{{ $offering['branch'] }}</td>
                            <td>{{ $offering['price'] }}</td>
                            <td><span class="badge">{{ __('app.statuses.'.$offering['status']) }}</span></td>
                            <td>
                                <a href="{{ route('schedule', ['provider' => $provider, 'offering' => $offering['id']]) }}">
                                    {{ __('app.schedule.title') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="card">
        <h2>{{ __('app.admin.staff') }}</h2>

        @if ($members === [])
            <p class="empty">{{ __('app.admin.no_staff') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.admin.member') }}</th>
                        <th>{{ __('app.admin.email') }}</th>
                        <th>{{ __('app.role') }}</th>
                        <th>{{ __('app.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($members as $member)
                        <tr wire:key="member-{{ $member['membership_id'] }}">
                            <td>{{ $member['user']['name'] }}</td>
                            <td>{{ $member['user']['email'] }}</td>
                            <td>
                                @foreach ($member['roles'] as $role)
                                    <span class="badge">{{ __('app.roles.'.$role) }}</span>
                                @endforeach
                            </td>
                            <td><span class="badge">{{ __('app.statuses.'.$member['status']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>{{ __('app.admin.add_member') }}</h2>
        <form wire:submit="addMember" novalidate>
            <div class="row">
                <div>
                    <label for="memberEmail">{{ __('app.admin.email') }}</label>
                    <input id="memberEmail" type="email" wire:model="memberEmail">
                    @error('memberEmail') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="memberRole">{{ __('app.role') }}</label>
                    <select id="memberRole" wire:model="memberRole">
                        <option value="booking_employee">{{ __('app.roles.booking_employee') }}</option>
                        <option value="doctor">{{ __('app.roles.doctor') }}</option>
                        <option value="provider_supervisor">{{ __('app.roles.provider_supervisor') }}</option>
                    </select>
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_member') }}</button>
        </form>
    </div>

    <div class="card">
        <h2>{{ __('app.admin.services') }}</h2>

        @if ($services === [])
            <p class="empty">{{ __('app.admin.no_services') }}</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th>{{ __('app.admin.code') }}</th>
                        <th>{{ __('app.admin.name_ar') }}</th>
                        <th>{{ __('app.admin.name_en') }}</th>
                        <th>{{ __('app.admin.duration') }}</th>
                        <th>{{ __('app.status') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($services as $service)
                        <tr wire:key="service-{{ $service['id'] }}">
                            <td>{{ $service['code'] }}</td>
                            <td>{{ $service['name_ar'] }}</td>
                            <td>{{ $service['name_en'] }}</td>
                            <td>{{ $service['duration'] }}</td>
                            <td><span class="badge">{{ __('app.statuses.'.$service['status']) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <h2>{{ __('app.admin.add_service') }}</h2>
        <form wire:submit="addService" novalidate>
            <div class="row">
                <div>
                    <label for="serviceCode">{{ __('app.admin.code') }}</label>
                    <input id="serviceCode" type="text" wire:model="serviceCode">
                    @error('serviceCode') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="serviceNameAr">{{ __('app.admin.name_ar') }}</label>
                    <input id="serviceNameAr" type="text" wire:model="serviceNameAr">
                    @error('serviceNameAr') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="serviceNameEn">{{ __('app.admin.name_en') }}</label>
                    <input id="serviceNameEn" type="text" wire:model="serviceNameEn">
                    @error('serviceNameEn') <span class="error">{{ $message }}</span> @enderror
                </div>
                <div>
                    <label for="serviceDuration">{{ __('app.admin.duration') }}</label>
                    <input id="serviceDuration" type="number" wire:model="serviceDuration">
                    @error('serviceDuration') <span class="error">{{ $message }}</span> @enderror
                </div>
            </div>
            <button type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_service') }}</button>
        </form>
    </div>
</div>
