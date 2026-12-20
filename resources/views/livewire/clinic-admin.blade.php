<div>
    <x-shell
        :provider="$provider"
        :heading="$sectionHeading !== null ? $sectionHeading : __('app.admin.title')"
        :sub="$sectionHeading !== null ? __('app.nav.settings') : __('app.admin.hint')"
    >
        @if ($notice !== null)
            <p class="notice" role="status">{{ $notice }}</p>
        @endif

        @if ($refusal !== null)
            <p class="alert" role="alert">{{ $refusal }}</p>
        @endif

        @if (in_array($section, ['all', 'clinic'], true))
        <div class="card">
            <div class="card-head"><h2>{{ __('app.admin.logo') }}</h2></div>
            <div class="card-body">
                <p class="muted small">{{ __('app.admin.logo_hint') }}</p>
                @php($adminLogo = \App\Support\Branding::logoUrl($provider))
                @if ($adminLogo !== null)
                    <img class="brand-logo" src="{{ $adminLogo }}" alt="">
                @endif
                <form wire:submit="saveLogo" class="row">
                    {{-- The upload is a place to put a file, not a grey button beside a
                         name: the whole field opens the picker, and the file's own name
                         sits inside it. --}}
                    <label class="file-field" for="logo-file">
                        <input class="file-input" id="logo-file" type="file" wire:model="logo" accept="image/*">
                        <span class="file-mark" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M12 16V4" /><path d="M7 9l5-5 5 5" />
                                <path d="M4 16v3a1 1 0 0 0 1 1h14a1 1 0 0 0 1-1v-3" />
                            </svg>
                        </span>
                        <span class="file-text">
                            <strong>{{ __('app.admin.choose_logo_file') }}</strong>
                            @php($logoName = $logo instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile ? $logo->getClientOriginalName() : null)
                            <small>{{ $logoName ?? __('app.admin.no_file_chosen') }}</small>
                        </span>
                    </label>
                    @error('logo') <span class="field-error">{{ $message }}</span> @enderror
                    <button data-guard wire:target="saveLogo" type="submit" class="btn">{{ __('app.admin.logo_upload') }}</button>
                </form>

                @if (\App\Support\Branding::signInIdentity($provider)['url'] !== null)
                    {{-- How the logo sits on the sign-in page. Offered only for a centre
                         that has a logo: the choice moves a picture that exists. --}}
                    <form wire:submit="saveLogoAppearance" class="row" style="margin-top:12px;align-items:flex-end;gap:12px;">
                        <div class="field" style="margin:0;">
                            <label for="logoSize">{{ __('app.admin.logo_size') }}</label>
                            <select id="logoSize" wire:model="logoSize">
                                @foreach (\App\Support\Branding::LOGO_SIZES as $size)
                                    <option value="{{ $size }}">{{ __('app.admin.logo_sizes.'.$size) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field" style="margin:0;">
                            <label for="logoPosition">{{ __('app.admin.logo_position') }}</label>
                            <select id="logoPosition" wire:model="logoPosition">
                                @foreach (\App\Support\Branding::LOGO_POSITIONS as $position)
                                    <option value="{{ $position }}">{{ __('app.admin.logo_positions.'.$position) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button data-guard wire:target="saveLogoAppearance" type="submit" class="btn btn-secondary">{{ __('app.admin.logo_appearance_save') }}</button>
                    </form>
                @endif
            </div>
        </div>

        @endif

        @if (in_array($section, ['all', 'branches'], true))
        <div class="card">
            <div class="card-head"><h2>{{ __('app.admin.branches') }}</h2></div>

            @if ($branches === [])
                <div class="card-body"><p class="muted small">{{ __('app.admin.no_branches') }}</p></div>
            @else
                <div class="table-wrap"><table class="table">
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
                                <td data-label="{{ __('app.admin.code') }}">{{ $branch['code'] }}</td>
                                <td data-label="{{ __('app.branch') }}">{{ $branch['name'] }}</td>
                                <td data-label="{{ __('app.admin.city') }}">{{ $branch['city'] ?? '—' }}</td>
                                <td data-label="{{ __('app.admin.timezone') }}">{{ $branch['timezone'] }}</td>
                                <td>
                                    <x-ui.badge :variant="$branch['status'] === 'active' ? 'ok' : 'neutral'">
                                        {{ __('app.statuses.'.$branch['status']) }}
                                    </x-ui.badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            <form class="card-body" wire:submit="addBranch" novalidate>
                <div class="form-grid">
                    <div class="field @error('branchCode') has-error @enderror">
                        <label for="branchCode">{{ __('app.admin.code') }}</label>
                        <input id="branchCode" type="text" wire:model="branchCode">
                        @error('branchCode') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('branchName') has-error @enderror">
                        <label for="branchName">{{ __('app.branch') }}</label>
                        <input id="branchName" type="text" wire:model="branchName">
                        @error('branchName') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('branchCity') has-error @enderror">
                        <label for="branchCity">{{ __('app.admin.city') }}</label>
                        <input id="branchCity" type="text" wire:model="branchCity">
                        @error('branchCity') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('branchTimezone') has-error @enderror">
                        <label for="branchTimezone">{{ __('app.admin.timezone') }}</label>
                        <input id="branchTimezone" type="text" dir="ltr" wire:model="branchTimezone">
                        @error('branchTimezone') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="form-actions">
                    <button data-guard wire:target="addBranch" class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_branch') }}</button>
                </div>
            </form>
        </div>

        @endif

        @if (in_array($section, ['all', 'specialties'], true))
        <div class="card">
            <div class="card-head"><h2>{{ __('app.admin.specialties') }}</h2></div>

            @if ($specialties === [])
                <div class="card-body"><p class="muted small">{{ __('app.admin.no_specialties') }}</p></div>
            @else
                <div class="card-body">
                    <ul class="muted small">
                        @foreach ($specialties as $specialty)
                            <li wire:key="specialty-{{ $specialty['id'] }}">{{ $specialty['name'] }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form class="card-body" wire:submit="addSpecialty" novalidate>
                <div class="form-grid">
                    <div class="field @error('specialtyName') has-error @enderror">
                        <label for="specialtyName">{{ __('app.admin.specialty') }}</label>
                        <input id="specialtyName" type="text" wire:model="specialtyName"
                               placeholder="{{ __('app.admin.specialty_hint') }}">
                        @error('specialtyName') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="form-actions">
                    <button data-guard wire:target="addSpecialty" class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_specialty') }}</button>
                </div>
            </form>
        </div>

        @endif

        @if (in_array($section, ['all', 'services'], true))
        <div class="card">
            <div class="card-head"><h2>{{ __('app.admin.services') }}</h2></div>

            @if ($services === [])
                <div class="card-body"><p class="muted small">{{ __('app.admin.no_services') }}</p></div>
            @else
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.admin.service_photo') }}</th>
                            <th>{{ __('app.admin.code') }}</th>
                            <th>{{ __('app.admin.name_ar') }}</th>
                            <th>{{ __('app.admin.name_en') }}</th>
                            <th>{{ __('app.admin.service_kind') }}</th>
                            <th>{{ __('app.admin.duration') }}</th>
                            <th>{{ __('app.admin.service_price') }}</th>
                            <th>{{ __('app.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($services as $service)
                            <tr wire:key="service-{{ $service['id'] }}">
                                <td data-label="{{ __('app.admin.service_photo') }}">
                                    @if (($service['photo'] ?? null) !== null)
                                        <img class="service-photo" src="{{ $service['photo'] }}" alt="">
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                    <button type="button" class="btn btn-secondary btn-sm"
                                            wire:click="startServicePhoto('{{ $service['id'] }}')">
                                        {{ __('app.admin.service_photo_pick') }}
                                    </button>
                                </td>
                                <td data-label="{{ __('app.admin.code') }}">{{ $service['code'] }}</td>
                                <td data-label="{{ __('app.admin.name_ar') }}">
                                    {{ $service['name_ar'] }}
                                    @if (! in_array($service['id'], $servicesLinked, true))
                                        <br><small class="muted">{{ __('app.admin.service_not_listed') }}</small>
                                    @endif
                                </td>
                                <td data-label="{{ __('app.admin.name_en') }}">{{ $service['name_en'] }}</td>
                                <td data-label="{{ __('app.admin.service_kind') }}">{{ __('app.admin.service_kinds.'.$service['kind']) }}</td>
                                <td class="num" data-label="{{ __('app.admin.duration') }}">{{ $service['duration'] }}</td>
                                <td class="num" data-label="{{ __('app.admin.service_price') }}">{{ $service['price'] ?? __('app.admin.no_price') }}</td>
                                <td>
                                    <x-ui.badge :variant="$service['status'] === 'active' ? 'ok' : 'neutral'">
                                        {{ __('app.statuses.'.$service['status']) }}
                                    </x-ui.badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif

            @if ($photoService !== '')
                <form class="card-body" wire:submit="uploadServicePhoto" novalidate>
                    <div class="inline-form">
                        <div class="field @error('servicePhoto') has-error @enderror">
                            <label for="servicePhoto">{{ __('app.admin.service_photo') }}</label>
                            <input id="servicePhoto" type="file" accept="image/*" wire:model="servicePhoto">
                            @error('servicePhoto') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('app.admin.service_photo_save') }}</button>
                        <button type="button" class="btn btn-secondary btn-sm" wire:click="startServicePhoto('{{ $photoService }}')">{{ __('app.admin.cancel') }}</button>
                    </div>
                </form>
            @endif

            <form class="card-body" wire:submit="addService" novalidate>
                <div class="form-grid">
                    <div class="field @error('serviceCode') has-error @enderror">
                        <label for="serviceCode">{{ __('app.admin.code') }}</label>
                        <input id="serviceCode" type="text" wire:model="serviceCode">
                        @error('serviceCode') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceNameAr') has-error @enderror">
                        <label for="serviceNameAr">{{ __('app.admin.name_ar') }}</label>
                        <input id="serviceNameAr" type="text" wire:model="serviceNameAr">
                        @error('serviceNameAr') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceNameEn') has-error @enderror">
                        <label for="serviceNameEn">{{ __('app.admin.name_en') }}</label>
                        <input id="serviceNameEn" type="text" wire:model="serviceNameEn">
                        @error('serviceNameEn') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceDuration') has-error @enderror">
                        <label for="serviceDuration">{{ __('app.admin.duration') }}</label>
                        <input id="serviceDuration" type="number" wire:model="serviceDuration">
                        @error('serviceDuration') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceKind') has-error @enderror">
                        <label for="serviceKind">{{ __('app.admin.service_kind') }}</label>
                        <select id="serviceKind" wire:model="serviceKind">
                            <option value="direct">{{ __('app.admin.service_kinds.direct') }}</option>
                            <option value="treatment">{{ __('app.admin.service_kinds.treatment') }}</option>
                            <option value="followup">{{ __('app.admin.service_kinds.followup') }}</option>
                        </select>
                        @error('serviceKind') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('servicePrice') has-error @enderror">
                        <label for="servicePrice">{{ __('app.admin.service_price') }}</label>
                        <input id="servicePrice" type="number" step="0.01" min="0" wire:model="servicePrice">
                        @error('servicePrice') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceSessions') has-error @enderror">
                        <label for="serviceSessions">{{ __('app.admin.service_sessions') }}</label>
                        <input id="serviceSessions" type="number" min="1" max="60" wire:model="serviceSessions">
                        @error('serviceSessions') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('newServicePhoto') has-error @enderror">
                        <label for="newServicePhoto">{{ __('app.admin.service_photo') }}</label>
                        <input id="newServicePhoto" type="file" accept="image/*" wire:model="newServicePhoto">
                        @error('newServicePhoto') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('serviceDescription') has-error @enderror">
                        <label for="serviceDescription">{{ __('app.admin.service_description') }}</label>
                        <input id="serviceDescription" type="text" wire:model="serviceDescription" maxlength="500">
                        @error('serviceDescription') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="form-actions">
                    <button data-guard wire:target="addService" class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_service') }}</button>
                </div>
            </form>
        </div>

        @endif

        @if (in_array($section, ['all', 'notifications'], true))
        <div class="card">
            <div class="card-head"><h2>{{ __('app.admin.notifications') }}</h2></div>
            <div class="card-body">
                <p class="muted small">{{ __('app.admin.reminder_hours_hint') }}</p>
                <form wire:submit="saveReminderHours" novalidate>
                    <div class="form-grid">
                        <div class="field @error('reminderHours') has-error @enderror">
                            <label for="reminderHours">{{ __('app.admin.reminder_hours') }}</label>
                            <input id="reminderHours" type="text" dir="ltr" wire:model="reminderHours" placeholder="24, 2">
                            @error('reminderHours') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    </div>
                    <div class="form-actions">
                        <button data-guard wire:target="saveReminderHours" class="btn btn-secondary btn-sm" type="submit">{{ __('app.admin.save_reminder_hours') }}</button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        @if (in_array($section, ['all', 'team'], true))
        <div class="card" id="offerings">
            <div class="card-head"><h2>{{ __('app.admin.offerings') }}</h2></div>

            <form class="card-body" wire:submit="addOffering" novalidate>
                <p class="muted small">{{ __('app.admin.offering_hint') }}</p>

                <div class="inline-form">
                    <div class="field @error('offeringDoctor') has-error @enderror">
                        <label for="offeringDoctor">{{ __('app.desk.doctor') }}</label>
                        <select id="offeringDoctor" wire:model.live="offeringDoctor">
                            <option value="">{{ __('app.admin.choose_doctor') }}</option>
                            @foreach ($doctorChoices as $doctorChoice)
                                <option value="{{ $doctorChoice['profile_id'] }}">{{ $doctorChoice['name'] }}</option>
                            @endforeach
                        </select>
                        @error('offeringDoctor') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('offeringBranch') has-error @enderror">
                        <label for="offeringBranch">{{ __('app.admin.branch') }}</label>
                        <select id="offeringBranch" wire:model.live="offeringBranch">
                            <option value="">{{ __('app.admin.branch_none') }}</option>
                            @foreach ($branches as $branchOption)
                                <option value="{{ $branchOption['id'] }}">{{ $branchOption['name'] }}</option>
                            @endforeach
                        </select>
                        @error('offeringBranch') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('offeringService') has-error @enderror">
                        <label for="offeringService">{{ __('app.booking.service') }}</label>
                        <select id="offeringService" wire:model.live="offeringService">
                            <option value="">{{ __('app.admin.choose_service') }}</option>
                            @foreach ($linkable as $linkableService)
                                <option value="{{ $linkableService['id'] }}">{{ $linkableService['name'] }} — {{ $linkableService['price'] }}</option>
                            @endforeach
                        </select>
                        @error('offeringService') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('offeringPrice') has-error @enderror">
                        <label for="offeringPrice">{{ __('app.booking.price') }}</label>
                        <input id="offeringPrice" type="text" dir="ltr" inputmode="decimal" wire:model="offeringPrice">
                        @error('offeringPrice') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('offeringDuration') has-error @enderror">
                        <label for="offeringDuration">{{ __('app.admin.duration') }}</label>
                        <input id="offeringDuration" type="text" dir="ltr" inputmode="numeric" wire:model="offeringDuration">
                        @error('offeringDuration') <span class="error">{{ $message }}</span> @enderror
                    </div>
                </div>

                <p class="muted small">
                    {{ __('app.admin.offering_defaults', ['booking' => __('app.admin.booking_instant'), 'collection' => __('app.admin.collection_at_clinic')]) }}
                </p>

                <label class="row small">
                    <input type="checkbox" wire:model.live="offeringAllServices">
                    {{ __('app.admin.offering_all_services') }}
                </label>

                @if ($offeringAllServices)
                    <ul class="small">
                        @foreach ($linkable as $linkableService)
                            <li>
                                {{ $linkableService['name'] }} — {{ $linkableService['price'] }} · {{ __('app.admin.offering_minutes', ['count' => $linkableService['duration']]) }}
                                @if ($linkableService['linked'])
                                    <span class="muted">({{ __('app.admin.offering_already_linked') }})</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                <div class="form-actions">
                    <button type="submit" class="btn btn-secondary btn-sm">{{ __('app.admin.add_offering') }}</button>
                </div>
            </form>

            @if ($offerings === [])
                <div class="card-body"><p class="muted small">{{ __('app.admin.no_offerings') }}</p></div>
            @else
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.booking.service') }}</th>
                            <th>{{ __('app.desk.doctor') }}</th>
                            <th>{{ __('app.desk.branch') }}</th>
                            <th>{{ __('app.booking.price') }}</th>
                            <th>{{ __('app.status') }}</th>
                            <th class="cell-actions">{{ __('app.next_step') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($offerings as $offering)
                            <tr wire:key="offering-{{ $offering['id'] }}">
                                <td>
                                    <span class="who">
                                        <strong>{{ $offering['service_ar'] }}</strong>
                                        <small>{{ $offering['service_en'] }}</small>
                                    </span>
                                </td>
                                <td>{{ $offering['doctor'] }}</td>
                                <td>{{ $offering['branch'] }}</td>
                                <td class="money">{{ $offering['price'] }}</td>
                                <td>
                                    <x-ui.badge :variant="$offering['status'] === 'active' ? 'ok' : 'neutral'">
                                        {{ __('app.statuses.'.$offering['status']) }}
                                    </x-ui.badge>
                                </td>
                                <td class="cell-actions">
                                    <a class="btn btn-secondary btn-sm" href="{{ route('schedule', \App\Support\OfferingAddress::parts($provider, (string) $offering['id']) ?? ['provider' => \App\Support\ProviderSlug::of($provider), 'doctor' => '', 'service' => '', 'branch' => '']) }}">
                                        {{ __('app.schedule.title') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>

        @endif

        @if (in_array($section, ['all', 'team'], true))
        <div class="card" id="team">
            <div class="card-head"><h2>{{ __('app.admin.staff') }}</h2></div>

            <form class="card-body" wire:submit="addMember" novalidate>
                <p class="muted small">{{ __('app.admin.member_hint') }}</p>
                <div class="inline-form">
                    <div class="field @error('memberName') has-error @enderror">
                        <label for="memberName">{{ __('app.admin.name') }}</label>
                        <input id="memberName" type="text" wire:model="memberName" autocomplete="off">
                        @error('memberName') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('memberEmail') has-error @enderror">
                        <label for="memberEmail">{{ __('app.admin.email') }}</label>
                        <input id="memberEmail" type="email" dir="ltr" wire:model="memberEmail">
                        @error('memberEmail') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('memberPassword') has-error @enderror">
                        <label for="memberPassword">{{ __('app.admin.temporary_password') }}</label>
                        <input id="memberPassword" type="text" dir="ltr" wire:model="memberPassword" autocomplete="new-password">
                        @error('memberPassword') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    <div class="field @error('memberRole') has-error @enderror">
                        <label for="memberRole">{{ __('app.role') }}</label>
                        <select id="memberRole" wire:model.live="memberRole">
                            <option value="booking_employee">{{ __('app.roles.booking_employee') }}</option>
                            <option value="doctor">{{ __('app.roles.doctor') }}</option>
                            <option value="provider_supervisor">{{ __('app.roles.provider_supervisor') }}</option>
                        </select>
                        @error('memberRole') <span class="error">{{ $message }}</span> @enderror
                    </div>
                    @php($needsBranch = $branches === [])
                    @php($needsSpecialty = $memberRole === 'doctor' && $specialties === [])
                    @if ($needsBranch || $needsSpecialty)
                        {{-- One message, in order, and only the steps that are actually
                             missing: the branch and the specialty are added from their own
                             sections, then the person comes back here. --}}
                        <div class="alert" role="alert">
                            <div>
                                <strong>
                                    {{ $memberRole === 'doctor' ? __('app.admin.setup_doctor_first') : __('app.admin.setup_employee_first') }}
                                </strong>
                                <ol class="alert-steps">
                                    @if ($needsBranch)
                                        <li>
                                            <a href="{{ route('branches') }}">{{ __('app.admin.setup_branch') }}</a>
                                        </li>
                                    @endif
                                    @if ($needsSpecialty)
                                        <li>
                                            <a href="{{ route('specialties') }}">{{ __('app.admin.setup_specialty') }}</a>
                                        </li>
                                    @endif
                                </ol>
                                <p>{{ __('app.admin.setup_then') }}</p>
                            </div>
                        </div>
                    @endif
                    @if ($memberRole !== 'provider_supervisor' && $branches !== [])
                        <div class="field @error('memberBranchId') has-error @enderror">
                            <label for="memberBranchId">{{ __('app.admin.branch') }}</label>
                            <select id="memberBranchId" wire:model="memberBranchId">
                                <option value="">{{ __('app.admin.branch_none') }}</option>
                                @foreach ($branches as $branchOption)
                                    <option value="{{ $branchOption['id'] }}">{{ $branchOption['name'] }}</option>
                                @endforeach
                            </select>
                            @error('memberBranchId') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endif
                    @if ($memberRole === 'booking_employee')
                        <div class="field @error('memberJobTitle') has-error @enderror">
                            <label for="memberJobTitle">{{ __('app.admin.job_title') }}</label>
                            <input id="memberJobTitle" type="text" list="jobTitles" wire:model="memberJobTitle"
                                   placeholder="{{ __('app.admin.job_title_hint') }}">
                            <datalist id="jobTitles">
                                <option value="{{ __('app.admin.job_titles.reception') }}"></option>
                                <option value="{{ __('app.admin.job_titles.call_center') }}"></option>
                            </datalist>
                            @error('memberJobTitle') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endif
                    @if ($memberRole === 'doctor')
                        <div class="field @error('memberLicense') has-error @enderror">
                            <label for="memberLicense">{{ __('app.admin.license_number') }}</label>
                            <input id="memberLicense" type="text" dir="ltr" inputmode="numeric"
                                   wire:model="memberLicense" placeholder="{{ __('app.admin.license_hint') }}">
                            @error('memberLicense') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('memberSpecialtyId') has-error @enderror">
                            <label for="memberSpecialtyId">{{ __('app.admin.specialty') }}</label>
                            <select id="memberSpecialtyId" wire:model="memberSpecialtyId">
                                <option value="">{{ __('app.admin.specialty_none') }}</option>
                                @foreach ($specialties as $specialty)
                                    <option value="{{ $specialty['id'] }}">{{ $specialty['name'] }}</option>
                                @endforeach
                            </select>
                            @error('memberSpecialtyId') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('memberNewSpecialty') has-error @enderror">
                            <label for="memberNewSpecialty">{{ __('app.admin.specialty_new') }}</label>
                            <input id="memberNewSpecialty" type="text" wire:model="memberNewSpecialty">
                            @error('memberNewSpecialty') <span class="error">{{ $message }}</span> @enderror
                        </div>
                    @endif
                    <button data-guard wire:target="addMember" class="btn btn-secondary btn-sm" type="submit" wire:loading.attr="disabled">{{ __('app.admin.add_member') }}</button>
                </div>
            </form>


            @if ($members === [])
                <div class="card-body"><p class="muted small">{{ __('app.admin.no_staff') }}</p></div>
            @else
                <div class="card-body tight">
                    <div class="row wrap">
                        @foreach (['all', 'doctor', 'booking_employee', 'provider_supervisor'] as $key)
                            <button type="button" class="btn btn-sm {{ $teamFilter === $key ? '' : 'btn-secondary' }}"
                                    wire:click="$set('teamFilter', '{{ $key }}')">
                                {{ $key === 'all' ? __('app.admin.team_all') : __('app.roles.'.$key) }}
                                <span class="num">{{ $teamCounts[$key] ?? 0 }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
                @if ($team === [])
                    <div class="card-body"><p class="muted small">{{ __('app.admin.team_none') }}</p></div>
                @else
                @foreach ($teamGroups as $groupKey => $groupMembers)
                    <div class="card-body tight">
                        <h3 class="team-group">
                            {{ __('app.admin.team_groups.'.$groupKey) }}
                            <span class="num">{{ count($groupMembers) }}</span>
                        </h3>
                    </div>
                <div class="table-wrap"><table class="table">
                    <thead>
                        <tr>
                            <th>{{ __('app.admin.member') }}</th>
                            <th>{{ __('app.admin.email') }}</th>
                            <th>{{ __('app.role') }}</th>
                            <th>{{ __('app.admin.branch') }}</th>
                            <th>{{ __('app.status') }}</th>
                            <th>{{ __('app.admin.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($groupMembers as $member)
                            <tr wire:key="member-{{ $member['membership_id'] }}">
                                <td>
                                    {{ $member['user']['name'] ?? '—' }}
                                    @if (($member['specialty'] ?? null) !== null)
                                        <br><small class="muted">{{ $member['specialty'] }}</small>
                                    @endif
                                    @php($link = $doctorLinks[$member['membership_id']] ?? null)
                                    @if ($link !== null && $link['linked'] === false)
                                        <br><small class="alert-text">
                                            {{ __('app.admin.doctor_not_listed') }}
                                            <a href="#offerings" wire:click="startOffering('{{ $link['profile'] }}')">{{ __('app.admin.link_it') }}</a>
                                        </small>
                                    @endif
                                </td>
                                <td>{{ $member['user']['email'] ?? '—' }}</td>
                                <td>
                                    <span class="row wrap">
                                        @foreach (($member['roles'] ?? []) as $role)
                                            <span class="chip">{{ $role === 'booking_employee' && ($member['job_title'] ?? null) !== null ? $member['job_title'] : __('app.roles.'.$role) }}</span>
                                        @endforeach
                                        @foreach (($member['capabilities'] ?? []) as $capability)
                                            <span class="chip">{{ __('app.capabilities.'.$capability) }}</span>
                                        @endforeach
                                    </span>
                                </td>
                                <td>{{ $teamBranches[$member['membership_id']] ?? '—' }}</td>
                                <td>
                                    <x-ui.badge :variant="($member['status'] ?? '') === 'active' ? 'ok' : 'warn'">
                                        {{ __('app.statuses.'.($member['status'] ?? 'inactive')) }}
                                    </x-ui.badge>
                                </td>
                                <td class="cell-actions">
                                    <span class="row wrap">
                                        <button type="button" class="btn btn-sm btn-secondary"
                                                wire:click="startEdit('{{ $member['membership_id'] }}')">
                                            {{ __('app.admin.edit_member') }}
                                        </button>
                                        <button type="button" class="btn btn-sm btn-secondary" data-guard
                                                wire:click="resetMemberPassword('{{ $member['membership_id'] }}')"
                                                wire:loading.attr="disabled">
                                            {{ __('app.admin.reset_password') }}
                                        </button>
                                        @if (($member['status'] ?? '') === 'active')
                                            <button type="button" class="btn btn-sm btn-danger"
                                                    wire:click="askSuspend('{{ $member['membership_id'] }}')">
                                                {{ __('app.admin.suspend_member') }}
                                            </button>
                                        @else
                                            <button type="button" class="btn btn-sm"
                                                    wire:click="activateMember('{{ $member['membership_id'] }}')">
                                                {{ __('app.admin.activate_member') }}
                                            </button>
                                        @endif
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                @endforeach
                @endif
            @endif

            @if ($editing !== null)
                <form class="card-body" wire:submit="saveEdit" novalidate>
                    <p class="muted small">{{ __('app.admin.edit_hint') }}</p>
                    <div class="inline-form">
                        <div class="field @error('editName') has-error @enderror">
                            <label for="editName">{{ __('app.admin.name') }}</label>
                            <input id="editName" type="text" wire:model="editName" autocomplete="off">
                            @error('editName') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('editEmail') has-error @enderror">
                            <label for="editEmail">{{ __('app.admin.email') }}</label>
                            <input id="editEmail" type="email" dir="ltr" wire:model="editEmail">
                            @error('editEmail') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field @error('editLicense') has-error @enderror">
                            <label for="editLicense">{{ __('app.admin.license_number') }}</label>
                            <input id="editLicense" type="text" dir="ltr" wire:model="editLicense">
                            @error('editLicense') <span class="error">{{ $message }}</span> @enderror
                        </div>
                        <div class="field field-wide">
                            <label>{{ __('app.admin.capabilities') }}</label>
                            <span class="chips">
                                @foreach (['operations', 'finance', 'collection', 'clinical', 'reports', 'staff'] as $capability)
                                    <label class="chip chip-pick">
                                        <input type="checkbox" value="{{ $capability }}" wire:model="editCapabilities">
                                        <span>{{ __('app.capabilities.'.$capability) }}</span>
                                    </label>
                                @endforeach
                            </span>
                        </div>
                        <button type="submit" class="btn" data-guard wire:target="saveEdit">{{ __('app.admin.save_changes') }}</button>
                        <button type="button" class="btn btn-secondary" wire:click="cancelEdit">{{ __('app.admin.cancel') }}</button>
                    </div>
                </form>
            @endif

            @if ($confirmingSuspend !== null)
                <div class="card-body">
                    <div class="gate" role="alert">
                        <div>
                            <p>{{ __('app.admin.suspend_confirm') }}</p>
                            @if ($suspendInfo !== [])
                                <p>{{ __('app.admin.suspend_visits', ['count' => count($suspendInfo)]) }}</p>
                                <ul class="small">
                                    @foreach (array_slice($suspendInfo, 0, 5) as $visit)
                                        <li>{{ $visit['starts_at'] }} — {{ $visit['patient'] }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="row">
                                <button type="button" class="btn btn-sm btn-danger" data-guard
                                        wire:click="suspendMember">{{ __('app.admin.suspend_yes') }}</button>
                                <button type="button" class="btn btn-sm btn-secondary"
                                        wire:click="cancelSuspend">{{ __('app.admin.cancel') }}</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            @if ($resetFor !== null)
                <div class="card-body">
                    <div class="notice" role="status">
                        <div>
                            <p>{{ __('app.admin.password_reset_for', ['name' => $resetFor['name']]) }}</p>
                            <p dir="ltr" style="font-weight:700;letter-spacing:.06em;font-size:var(--t-lg);">{{ $resetFor['password'] }}</p>
                            <p class="small">{{ __('app.admin.password_reset_once') }}</p>
                            <button type="button" class="btn btn-sm" wire:click="dismissReset">
                                {{ __('app.admin.password_reset_done') }}
                            </button>
                        </div>
                    </div>
                </div>
            @endif

        </div>
        @endif
    </x-shell>
</div>
