<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Models\User;
use App\Services\ProviderCatalogue;
use App\Services\ProviderStaff;
use App\Services\StaffRefused;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * The clinic's own setup: its branches, the services it sells and the team.
 *
 * Both lists are the provider's own rows, and both writes go through
 * ProviderCatalogue, the service the API uses, so a branch or a service created here
 * is the same row the marketplace and the desk read. Opening the screen is the
 * `provider_staff` gate's decision, exactly as the API's staff routes are.
 */
#[Layout('components.layouts.app')]
final class ClinicAdmin extends Component
{
    use GuardsRepeatedSubmission;

    use WithFileUploads;

    public string $provider = '';

    #[Validate('required|string|min:2|max:20')]
    public string $branchCode = '';

    #[Validate('required|string|min:2|max:120')]
    public string $branchName = '';

    #[Validate('nullable|string|max:120')]
    public string $branchCity = '';

    #[Validate('required|string|max:64')]
    public string $branchTimezone = 'Africa/Cairo';

    #[Validate('required|string|min:2|max:30')]
    public string $serviceCode = '';

    #[Validate('required|string|min:2|max:120')]
    public string $serviceNameAr = '';

    #[Validate('required|string|min:2|max:120')]
    public string $serviceNameEn = '';

    #[Validate('required|integer|min:5|max:240')]
    public int $serviceDuration = 30;

    #[Validate('required|string|email:rfc|max:254')]
    public string $memberEmail = '';

    #[Validate('nullable|string|min:2|max:255|required_with:memberPassword')]
    public string $memberName = '';

    #[Validate('nullable|string|min:12|required_with:memberName')]
    public string $memberPassword = '';

    #[Validate('required|string|in:provider_supervisor,doctor,booking_employee')]
    public string $memberRole = 'booking_employee';

    public ?string $notice = null;

    /** The centre's own logo, if it has uploaded one; the shipped file otherwise. */
    public mixed $logo = null;

    public ?string $refusal = null;

    public function mount(string $provider): void
    {
        $this->provider = $provider;

        Gate::authorize('provider_staff', [$provider]);
    }

    public function addBranch(ProviderCatalogue $catalogue): void
    {
        if (! $this->claimOnce('add-branch')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->validate([
            'branchCode' => ['required', 'string', 'min:2', 'max:20'],
            'branchName' => ['required', 'string', 'min:2', 'max:120'],
            'branchCity' => ['nullable', 'string', 'max:120'],
            'branchTimezone' => ['required', 'string', 'max:64'],
        ]);

        try {
            $catalogue->createBranch($this->provider, [
                'code' => $this->branchCode,
                'name' => $this->branchName,
                'city' => $this->branchCity === '' ? null : $this->branchCity,
                'timezone' => $this->branchTimezone,
            ]);
        } catch (QueryException) {
            $this->refusal = __('app.admin.duplicate');

            return;
        }

        $this->notice = __('app.admin.branch_added');
        $this->branchCode = '';
        $this->branchName = '';
        $this->branchCity = '';
    }

    public function addService(ProviderCatalogue $catalogue): void
    {
        if (! $this->claimOnce('add-service')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->validate([
            'serviceCode' => ['required', 'string', 'min:2', 'max:30'],
            'serviceNameAr' => ['required', 'string', 'min:2', 'max:120'],
            'serviceNameEn' => ['required', 'string', 'min:2', 'max:120'],
            'serviceDuration' => ['required', 'integer', 'min:5', 'max:240'],
        ]);

        try {
            $catalogue->createService($this->provider, [
                'service_code' => $this->serviceCode,
                'name_ar' => $this->serviceNameAr,
                'name_en' => $this->serviceNameEn,
                'default_duration_minutes' => $this->serviceDuration,
            ]);
        } catch (QueryException) {
            $this->refusal = __('app.admin.duplicate');

            return;
        }

        $this->notice = __('app.admin.service_added');
        $this->serviceCode = '';
        $this->serviceNameAr = '';
        $this->serviceNameEn = '';
    }

    /**
     * Adding a member is the staff service's decision, not this screen's: it checks what
     * the caller may grant, refuses a duplicate membership and records the affiliation
     * when the role is `doctor`.
     */
    public function addMember(ProviderStaff $staff): void
    {
        if (! $this->claimOnce('add-member')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate([
            'memberEmail' => ['required', 'string', 'email:rfc', 'max:254'],
            'memberRole' => ['required', 'string', 'in:provider_supervisor,doctor,booking_employee'],
            // Both, or neither: a name and a password are what create the account an
            // address with no account needs.
            'memberName' => ['nullable', 'string', 'min:2', 'max:255', 'required_with:memberPassword'],
            'memberPassword' => ['nullable', 'string', 'min:12', 'required_with:memberName'],
        ]);

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $staff->add($this->provider, (string) $user->id, [
                'email' => $this->memberEmail,
                'name' => $this->memberName === '' ? null : $this->memberName,
                'password' => $this->memberPassword === '' ? null : $this->memberPassword,
                'role' => $this->memberRole,
            ]);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        $this->notice = __('app.admin.member_added');
        $this->memberEmail = '';
        $this->memberName = '';
        $this->memberPassword = '';
    }

    /**
     * The centre uploads its logo once; every screen and the favicon read it from there.
     */
    public function saveLogo(): void
    {
        if (! $this->claimOnce('save-logo')) {
            return;
        }

        $this->validate(['logo' => ['required', 'image', 'max:2048']]);
        $this->notice = null;

        if ($this->logo === null) {
            return;
        }

        $path = $this->logo->store('branding', 'public');

        DB::table('providers')->where('id', $this->provider)->update([
            'logo_path' => $path,
            'updated_at' => now(),
        ]);

        $this->logo = null;
        $this->notice = __('app.admin.logo_saved');
    }

    public function render(): mixed
    {
        $branches = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'city', 'timezone', 'status'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'code' => (string) $row->code,
                'name' => (string) $row->name,
                'city' => $row->city === null ? null : (string) $row->city,
                'timezone' => (string) $row->timezone,
                'status' => (string) $row->status,
            ])
            ->all();

        $services = DB::table('provider_services')
            ->where('provider_id', $this->provider)
            ->orderBy('service_code')
            ->get(['id', 'service_code', 'name_ar', 'name_en', 'default_duration_minutes', 'status'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'code' => (string) $row->service_code,
                'name_ar' => (string) $row->name_ar,
                'name_en' => (string) $row->name_en,
                'duration' => (int) $row->default_duration_minutes,
                'status' => (string) $row->status,
            ])
            ->all();

        $members = (new ProviderStaff)->members($this->provider);

        $offerings = DB::table('doctor_service_branches as o')
            ->leftJoin('provider_services as s', 's.id', '=', 'o.provider_service_id')
            ->leftJoin('branches as b', 'b.id', '=', 'o.branch_id')
            ->leftJoin('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
            ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
            ->where('o.provider_id', $this->provider)
            ->orderBy('o.created_at')
            ->get([
                'o.id',
                'o.status',
                'o.price_minor',
                'o.currency',
                's.name_ar as service_name_ar',
                's.name_en as service_name_en',
                'b.name as branch_name',
                'u.name as doctor_name',
            ])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'service_ar' => (string) ($row->service_name_ar ?? '—'),
                'service_en' => (string) ($row->service_name_en ?? '—'),
                'doctor' => $row->doctor_name === null ? '—' : (string) $row->doctor_name,
                'branch' => $row->branch_name === null ? '—' : (string) $row->branch_name,
                'price' => number_format(((int) $row->price_minor) / 100, 2).' '.((string) $row->currency),
                'status' => (string) $row->status,
            ])
            ->all();

        return view('livewire.clinic-admin', [
            'branches' => $branches,
            'services' => $services,
            'members' => $members,
            'offerings' => $offerings,
        ]);
    }
}
