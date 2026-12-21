<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Audit\AuditLog;
use App\Livewire\Concerns\GuardsRepeatedSubmission;
use App\Membership\Workspace;
use App\Models\User;
use App\Notifications\Outbox;
use App\Services\DoctorRegistration;
use App\Services\ProviderCatalogue;
use App\Services\ProviderStaff;
use App\Services\StaffRefused;
use App\Support\Branding;
use App\Support\Display;
use App\Support\Money;
use App\Support\ServicePhoto;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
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

    /**
     * Which settings section this page shows. `all` is the whole setup screen the old
     * admin URL still opens; the five section names are the pages the sidebar links to.
     */
    public string $section = 'all';

    /** The hours before a visit the clinic reminds the patient, as the form shows them. */
    public string $reminderHours = '';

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

    /** What the service is: asked for directly, opened by a doctor, or the follow-up charge. */
    #[Validate('required|string|in:direct,treatment,followup')]
    public string $serviceKind = 'direct';

    /** The centre's own price for the service, in pounds. Empty leaves it unpriced. */
    #[Validate('nullable|numeric|min:0|max:1000000')]
    public string $servicePrice = '';

    /** How many visits the service takes. Empty means it is not counted. */
    #[Validate('nullable|integer|min:1|max:60')]
    public string $serviceSessions = '';

    #[Validate('nullable|string|max:500')]
    public string $serviceDescription = '';

    /** A speciality the centre names for itself, added from this screen. */
    #[Validate('required|string|min:2|max:120')]
    public string $specialtyName = '';

    /** The speciality a new doctor holds, picked from the centre's list... */
    public string $memberSpecialtyId = '';

    /** ...or typed here, in which case it joins the list. */
    #[Validate('nullable|string|max:120')]
    public string $memberNewSpecialty = '';

    #[Validate('required|string|email:rfc|max:254')]
    public string $memberEmail = '';

    #[Validate('required|string|min:2|max:255')]
    public string $memberName = '';

    #[Validate('required|string|min:12')]
    public string $memberPassword = '';

    /** The syndicate number, which is what makes a doctor a doctor. */
    #[Validate('nullable|string|min:4|max:60')]
    public string $memberLicense = '';

    #[Validate('required|string|in:provider_supervisor,doctor,booking_employee')]
    public string $memberRole = 'booking_employee';

    /** The branch a member works in: every employee belongs to one. */
    public string $memberBranchId = '';

    /** What the clinic calls the post: reception, call centre, or a name of its own. */
    public string $memberJobTitle = 'استقبال';

    /** Which role the team list is narrowed to: `all`, or one of the roles below. */
    public string $teamFilter = 'all';

    // The link that puts a doctor on the marketplace: one service, one branch, one price.
    public string $offeringDoctor = '';

    public string $offeringService = '';

    public string $offeringBranch = '';

    /** In the clinic's currency, as typed: the price the patient will see. */
    public string $offeringPrice = '';

    public string $offeringDuration = '';

    /** Apply the doctor to every service the centre offers at that branch, in one press. */
    public bool $offeringAllServices = false;

    /** The picture being uploaded for an existing service, and which service it is for. */
    public mixed $servicePhoto = null;

    public string $photoService = '';

    /** The picture the add-service form carries, saved with the service it belongs to. */
    public mixed $newServicePhoto = null;

    /** How the logo appears on the sign-in page: the centre's choice, not the screen's. */
    public string $logoSize = 'medium';

    public string $logoPosition = 'inside_card';

    public ?string $notice = null;

    /** The centre's own logo, if it has uploaded one; the shipped file otherwise. */
    public mixed $logo = null;

    public ?string $refusal = null;

    /**
     * The temporary password the manager just handed over; shown once, then dropped.
     *
     * @var array{membership_id: string, name: string, password: string}|null
     */
    public ?array $resetFor = null;

    /** The member whose details are open for correction, and the values being edited. */
    public ?string $editing = null;

    #[Validate('required|string|min:2|max:255')]
    public string $editName = '';

    #[Validate('required|string|email:rfc|max:254')]
    public string $editEmail = '';

    #[Validate('nullable|string|digits_between:4,60')]
    public string $editLicense = '';

    /**
     * What this member may open, as the manager sets it. The service decides whether the
     * manager may hand any of it out; the screen only shows the list.
     *
     * @var array<int, string>
     */
    public array $editCapabilities = [];

    /** The member whose suspension is waiting for a second click. */
    public ?string $confirmingSuspend = null;

    /**
     * The visits the member still has ahead of them, loaded when the manager asks to
     * suspend: they stay confirmed, so they are the decision, not a footnote.
     *
     * @var array<int, array{id: string, starts_at: string, patient: string}>
     */
    public array $suspendInfo = [];

    public function mount(?string $provider = null, ?string $section = null): void
    {
        // Every part of the setup has its own page now, and none of them names a clinic:
        // the clinic comes from the signed-in person. A page that carries a section in
        // its URL (the old links) still opens on that section.
        $onSettings = $provider === null || $provider === '';

        $this->section = $section === null || $section === ''
            ? ($this->sectionFromRoute() ?? ($onSettings ? 'clinic' : 'team'))
            : $section;

        $resolved = $onSettings ? $this->ownProvider() : $provider;

        if ($resolved === null) {
            abort(403);
        }

        $this->provider = $resolved;

        Gate::authorize('provider_staff', [$resolved]);

        $identity = Branding::signInIdentity($resolved);
        $this->logoSize = $identity['size'];
        $this->logoPosition = $identity['position'];
        $this->reminderHours = self::hoursToText(
            DB::table('providers')->where('id', $resolved)->value('reminder_hours')
        );
    }

    /**
     * The section this page draws, read from the route that opened it.
     *
     * One component serves five pages, and each page is its own URL: the route name is
     * what says which part of the setup the person asked for.
     */
    private function sectionFromRoute(): ?string
    {
        return match ((string) request()->route()?->getName()) {
            'settings' => 'clinic',
            'branches' => 'branches',
            'specialties' => 'specialties',
            'services' => 'services',
            'team' => 'team',
            'settings.notifications' => 'notifications',
            default => null,
        };
    }

    /**
     * The clinic whose settings a member opens when the URL names none.
     */
    private function ownProvider(): ?string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            return null;
        }

        $entries = app(Workspace::class)->forUser((string) $user->id);

        if ($entries === []) {
            return null;
        }

        $first = $entries[0];

        return isset($first['provider_id']) && is_string($first['provider_id']) && $first['provider_id'] !== ''
            ? $first['provider_id']
            : null;
    }

    /**
     * The stored reminder hours as the form's comma-separated text.
     */
    private static function hoursToText(mixed $stored): string
    {
        if (! is_string($stored) || $stored === '') {
            return '';
        }

        /** @var mixed $decoded */
        $decoded = json_decode($stored, true);

        if (! is_array($decoded)) {
            return '';
        }

        $hours = [];

        foreach ($decoded as $value) {
            if (is_int($value)) {
                $hours[] = (string) $value;
            } elseif (is_string($value) && $value !== '' && ctype_digit($value)) {
                $hours[] = (string) (int) $value;
            }
        }

        return implode(', ', $hours);
    }

    /**
     * The heading a section page carries, or null for the whole setup screen.
     */
    private function sectionHeading(): ?string
    {
        return match ($this->section) {
            'clinic' => (string) __('app.nav.settings_clinic'),
            'branches' => (string) __('app.nav.settings_branches'),
            'specialties' => (string) __('app.nav.settings_specialties'),
            'services' => (string) __('app.nav.settings_services'),
            'notifications' => (string) __('app.nav.settings_notifications'),
            'team' => (string) __('app.nav.team'),
            default => null,
        };
    }

    /**
     * The hours before a visit the clinic wants the patient reminded, kept as a short
     * list of whole hours on the provider, the same column the reminder job reads.
     */
    public function saveReminderHours(): void
    {
        if (! $this->claimOnce('save-reminder-hours')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $hours = [];

        foreach (explode(',', $this->reminderHours) as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            if (! ctype_digit($part) || (int) $part < 1 || (int) $part > 168) {
                $this->refusal = (string) __('app.admin.reminder_hours_invalid');

                return;
            }

            $hours[] = (int) $part;
        }

        $hours = array_values(array_unique($hours));
        sort($hours);

        DB::table('providers')
            ->where('id', $this->provider)
            ->update([
                'reminder_hours' => $hours === [] ? null : (string) json_encode($hours),
                'updated_at' => now(),
            ]);

        $this->reminderHours = implode(', ', array_map(static fn (int $hour): string => (string) $hour, $hours));
        $this->notice = (string) __('app.admin.reminder_hours_saved');
    }

    /**
     * Save how the centre's logo appears on its sign-in page.
     *
     * Only a centre that has a logo is offered this: the settings move a picture that
     * exists, and hiding them for a centre without one keeps the screen from promising
     * a change it cannot show.
     */
    public function saveLogoAppearance(): void
    {
        if (! $this->claimOnce('save-logo-appearance')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate([
            'logoSize' => ['required', Rule::in(Branding::LOGO_SIZES)],
            'logoPosition' => ['required', Rule::in(Branding::LOGO_POSITIONS)],
        ]);

        DB::table('providers')->where('id', $this->provider)->update([
            'logo_size' => $this->logoSize,
            'logo_position' => $this->logoPosition,
            'updated_at' => now(),
        ]);

        $this->notice = __('app.admin.logo_appearance_saved');
    }

    public function addBranch(ProviderCatalogue $catalogue): void
    {
        if (! $this->claimOnce('add-branch')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;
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
        $this->resetFor = null;
        $this->validate([
            'serviceCode' => ['required', 'string', 'min:2', 'max:30'],
            'serviceNameAr' => ['required', 'string', 'min:2', 'max:120'],
            'serviceNameEn' => ['required', 'string', 'min:2', 'max:120'],
            'serviceDuration' => ['required', 'integer', 'min:5', 'max:240'],
            'serviceKind' => ['required', 'string', 'in:direct,treatment,followup'],
            'servicePrice' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'serviceSessions' => ['nullable', 'integer', 'min:1', 'max:60'],
            'serviceDescription' => ['nullable', 'string', 'max:500'],
            'newServicePhoto' => ['nullable', 'image', 'max:2048'],
        ]);

        try {
            $serviceId = $catalogue->createService($this->provider, [
                'service_code' => $this->serviceCode,
                'name_ar' => $this->serviceNameAr,
                'name_en' => $this->serviceNameEn,
                'default_duration_minutes' => $this->serviceDuration,
                'kind' => $this->serviceKind,
                'description_ar' => trim($this->serviceDescription) === '' ? null : trim($this->serviceDescription),
                'default_sessions' => trim($this->serviceSessions) === '' ? null : (int) $this->serviceSessions,
                'list_price_minor' => trim($this->servicePrice) === ''
                    ? null
                    : (Money::toMinor($this->servicePrice) ?? 0),
            ]);
        } catch (QueryException) {
            $this->refusal = __('app.admin.duplicate');

            return;
        }

        // The picture the form carried is the new service's, so it is written now that the
        // row it belongs to exists.
        if ($this->newServicePhoto instanceof UploadedFile) {
            $this->storeServicePhoto($serviceId, $this->newServicePhoto);
            $this->newServicePhoto = null;
        }

        $this->notice = __('app.admin.service_added');
        $this->serviceCode = '';
        $this->serviceNameAr = '';
        $this->serviceNameEn = '';
        $this->serviceKind = 'direct';
        $this->servicePrice = '';
        $this->serviceSessions = '';
        $this->serviceDescription = '';
    }

    /**
     * The centre names its own specialities: the list is the centre's, so a new one is
     * typed here and is offered to the next doctor without a release.
     */
    /**
     * Choosing a service fills the price and the length the clinic already set for it.
     *
     * The two numbers are still the manager's to change: a doctor may cost more than the
     * service's list price, and the length is what the slots are cut at.
     */
    public function updatedOfferingService(): void
    {
        foreach ($this->linkableServices() as $service) {
            if ($service['id'] !== $this->offeringService) {
                continue;
            }

            $this->offeringPrice = $service['price_input'];
            $this->offeringDuration = (string) $service['duration'];
        }
    }

    /** Open the link form already naming the doctor or the service the screen pointed at. */
    public function startOffering(string $doctorProfileId = '', string $serviceId = ''): void
    {
        $this->notice = null;
        $this->refusal = null;

        if ($doctorProfileId !== '') {
            $this->offeringDoctor = $doctorProfileId;
        }

        if ($serviceId !== '') {
            $this->offeringService = $serviceId;
            $this->updatedOfferingService();
        }
    }

    /**
     * Put a doctor on the marketplace: the offering is the row the app reads.
     *
     * A doctor and a service on their own sell nothing - the marketplace lists offerings,
     * and an offering names the doctor, the service and the branch, with the price and the
     * length the visit is cut at. One press creates one; the whole-branch switch creates
     * the same row for every service the centre sells there, at each service's own price
     * and length, and says which ones it skipped because they were already linked.
     */
    public function addOffering(ProviderCatalogue $catalogue): void
    {
        if (! $this->claimOnce('add-offering')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        $this->validate([
            'offeringDoctor' => ['required', 'string', 'uuid'],
            'offeringBranch' => ['required', 'string', 'uuid'],
            'offeringService' => ['nullable', 'string', 'uuid'],
            'offeringPrice' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'offeringDuration' => ['nullable', 'integer', 'min:5', 'max:480'],
        ]);

        if (! $this->isOwnDoctor($this->offeringDoctor)) {
            $this->refusal = __('app.admin.offering_refusals.doctor_not_found');

            return;
        }

        if ($this->offeringAllServices) {
            $this->addOfferingForEveryService($catalogue);

            return;
        }

        if ($this->offeringService === '') {
            $this->refusal = __('app.admin.offering_refusals.service_required');

            return;
        }

        $created = $this->createOffering($catalogue, [
            'branch_id' => $this->offeringBranch,
            'doctor_profile_id' => $this->offeringDoctor,
            'provider_service_id' => $this->offeringService,
            'duration_minutes' => (int) $this->offeringDuration,
            'price_minor' => Money::toMinor($this->offeringPrice) ?? 0,
        ]);

        if (! $created) {
            return;
        }

        $this->notice = __('app.admin.offering_added');
        $this->offeringService = '';
        $this->offeringPrice = '';
        $this->offeringDuration = '';
    }

    /** One press, every service the centre sells at that branch. */
    private function addOfferingForEveryService(ProviderCatalogue $catalogue): void
    {
        $created = 0;

        foreach ($this->linkableServices() as $service) {
            if ($service['linked']) {
                continue;
            }

            $done = $this->createOffering($catalogue, [
                'branch_id' => $this->offeringBranch,
                'doctor_profile_id' => $this->offeringDoctor,
                'provider_service_id' => $service['id'],
                'duration_minutes' => $service['duration'],
                'price_minor' => Money::toMinor((string) $service['price_input']) ?? 0,
            ]);

            if (! $done) {
                return;
            }

            $created++;
        }

        $this->notice = $created === 0
            ? __('app.admin.offerings_already_linked')
            : __('app.admin.offerings_added', ['count' => Display::number($created)]);
    }

    /**
     * Create one offering, and say what happened when the catalogue refuses it.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function createOffering(ProviderCatalogue $catalogue, array $attributes): bool
    {
        try {
            $catalogue->createOffering($this->provider, $attributes);
        } catch (InvalidArgumentException $refused) {
            $key = 'app.admin.offering_refusals.'.$refused->getMessage();
            $this->refusal = __($key) === $key ? __('app.admin.offering_refusals.refused') : __($key);

            return false;
        }

        return true;
    }

    /** Open (or close) the picture form for one service. */
    public function startServicePhoto(string $serviceId): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->servicePhoto = null;
        $this->photoService = $this->photoService === $serviceId ? '' : $serviceId;
    }

    /**
     * Replace one service's picture.
     *
     * The bytes go in the row, not on the disk: the disk this runs on keeps neither the
     * file nor a public path to it, and the picture has to survive a deploy and reach the
     * app, which loads it by URL.
     */
    public function uploadServicePhoto(): void
    {
        if (! $this->claimOnce('service-photo')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;

        $this->validate(['servicePhoto' => ['required', 'image', 'max:2048']]);

        if ($this->servicePhoto === null || $this->photoService === '') {
            return;
        }

        // The form names a service, and a browser can name any id it likes: the answer is
        // the row, not the field.
        $own = DB::table('provider_services')
            ->where('provider_id', $this->provider)
            ->where('id', $this->photoService)
            ->exists();

        if (! $own) {
            $this->refusal = __('app.admin.service_photo_refused');

            return;
        }

        if (! $this->servicePhoto instanceof UploadedFile) {
            return;
        }

        $this->storeServicePhoto($this->photoService, $this->servicePhoto);

        $this->servicePhoto = null;
        $this->photoService = '';
        $this->notice = __('app.admin.service_photo_saved');
    }

    /** Write one picture over whatever the service carried before. */
    private function storeServicePhoto(string $serviceId, UploadedFile $file): void
    {
        $bytes = (string) file_get_contents((string) $file->getRealPath());
        $now = now();

        DB::table('service_photos')->updateOrInsert(
            ['provider_service_id' => $serviceId],
            [
                'id' => (string) Str::uuid(),
                'provider_id' => $this->provider,
                'mime_type' => (string) $file->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );
    }

    public function addSpecialty(): void
    {
        if (! $this->claimOnce('add-specialty')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        $this->validate(['specialtyName' => ['required', 'string', 'min:2', 'max:120']]);

        $name = trim($this->specialtyName);

        if (DB::table('specialties')->where('provider_id', $this->provider)->where('name', $name)->exists()) {
            $this->refusal = __('app.admin.specialty_exists');

            return;
        }

        DB::table('specialties')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $this->provider,
            'name' => $name,
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->notice = __('app.admin.specialty_added');
        $this->specialtyName = '';
    }

    /**
     * Adding a member is the staff service's decision, not this screen's: it checks what
     * the caller may grant, refuses a duplicate membership and records the affiliation
     * when the role is `doctor`.
     */
    /**
     * The administration registers the person, so this always creates the account.
     *
     * There is no linking here on purpose: a typed address is not proof of who holds it,
     * so an address that already has an account stops the hire with one line instead of
     * attaching somebody else's login to this clinic. A doctor arrives with the syndicate
     * number that makes the profile, and the temporary password the administration
     * chooses is the one they replace at first sign-in.
     */
    /**
     * The licence number is a doctor's. A role changed away from doctor empties it, so a
     * receptionist's form never carries a licence nobody will read.
     */
    public function updatedMemberRole(): void
    {
        if ($this->memberRole !== 'doctor') {
            $this->memberLicense = '';
        }
    }

    public function addMember(ProviderStaff $staff): void
    {
        if (! $this->claimOnce('add-member')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        $this->validate([
            'memberName' => ['required', 'string', 'min:2', 'max:255'],
            'memberEmail' => ['required', 'string', 'email:rfc', 'max:254'],
            'memberPassword' => ['required', 'string', 'min:12'],
            'memberRole' => ['required', 'string', 'in:provider_supervisor,doctor,booking_employee'],
            'memberLicense' => ['nullable', 'string', 'digits_between:4,60', 'required_if:memberRole,doctor'],
            // Blank is not an error: a booking employee without a title is on the desk,
            // which is the same default the form opens with.
            'memberJobTitle' => ['nullable', 'string', 'max:40'],
            'memberSpecialtyId' => ['nullable', 'string', 'uuid'],
            'memberNewSpecialty' => ['nullable', 'string', 'max:120'],
            // An employee works in a branch; a supervisor runs the centre, so the
            // branch is theirs to leave empty.
            'memberBranchId' => ['nullable', 'string', 'uuid'],
        ]);

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $email = Str::lower(trim($this->memberEmail));

        // One account per address. A used address is a stop, not a merge.
        if (DB::table('users')->where('email', $email)->exists()) {
            $this->refusal = __('app.admin.member_refusals.email_taken');

            return;
        }

        $license = trim($this->memberLicense);

        if ($this->memberRole === 'doctor'
            && DB::table('doctor_profiles')->where('license_number', $license)->exists()) {
            $this->refusal = __('app.admin.member_refusals.license_taken');

            return;
        }

        try {
            $member = $staff->add($this->provider, (string) $user->id, [
                'email' => $email,
                'name' => $this->memberName,
                'password' => $this->memberPassword,
                'role' => $this->memberRole,
                'job_title' => $this->memberRole === 'booking_employee' ? trim($this->memberJobTitle) : null,
                'branch_id' => $this->memberRole === 'provider_supervisor' || $this->memberBranchId === ''
                    ? null
                    : $this->memberBranchId,
            ]);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        if ($this->memberRole === 'doctor') {
            $doctorUserId = (string) DB::table('users')->where('email', $email)->value('id');

            if ($doctorUserId !== ''
                && DB::table('doctor_profiles')->where('user_id', $doctorUserId)->doesntExist()) {
                (new DoctorRegistration)->register($doctorUserId, $license);
            }

            // The affiliation is recorded here rather than by the staff service: that
            // service records it only for a profile that already exists, and the web
            // flow registers the profile a line above. One place, one row.
            $doctorProfileId = $doctorUserId === ''
                ? null
                : DB::table('doctor_profiles')->where('user_id', $doctorUserId)->value('id');

            if (is_string($doctorProfileId)) {
                $specialtyId = $this->resolveSpecialty();
                $existing = DB::table('doctor_affiliations')
                    ->where('provider_id', $this->provider)
                    ->where('doctor_profile_id', $doctorProfileId)
                    ->value('id');
                $now = now();

                if (is_string($existing)) {
                    DB::table('doctor_affiliations')
                        ->where('provider_id', $this->provider)
                        ->where('id', $existing)
                        ->update([
                            'status' => 'active',
                            'verification_status' => 'verified',
                            'specialty_id' => $specialtyId,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('doctor_affiliations')->insert([
                        'id' => (string) Str::uuid(),
                        'provider_id' => $this->provider,
                        'doctor_profile_id' => $doctorProfileId,
                        'branch_id' => null,
                        'specialty_id' => $specialtyId,
                        'status' => 'active',
                        'verification_status' => 'verified',
                        'starts_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        // The same trail the API writes: who created which account, and what it can do.
        (new AuditLog)->record(
            $this->provider,
            (string) $user->id,
            null,
            'member.added',
            'provider_membership',
            (string) ($member['id'] ?? ''),
            [],
            $member,
        );

        $this->notice = __('app.admin.member_added');
        $this->memberName = '';
        $this->memberEmail = '';
        $this->memberPassword = '';
        $this->memberJobTitle = 'استقبال';
        $this->memberLicense = '';
        $this->memberBranchId = '';
        $this->memberSpecialtyId = '';
        $this->memberNewSpecialty = '';
    }

    /**
     * The speciality the manager picked, or the one they typed: a new name joins the
     * centre's list first, so the next doctor finds it there.
     */
    private function resolveSpecialty(): ?string
    {
        $new = trim($this->memberNewSpecialty);

        if ($new !== '') {
            $existing = DB::table('specialties')
                ->where('provider_id', $this->provider)
                ->where('name', $new)
                ->value('id');

            if (is_string($existing)) {
                return $existing;
            }

            $id = (string) Str::uuid();
            $now = now();

            DB::table('specialties')->insert([
                'id' => $id,
                'provider_id' => $this->provider,
                'name' => $new,
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return $id;
        }

        return $this->memberSpecialtyId === '' ? null : $this->memberSpecialtyId;
    }

    /**
     * Replaces a member's password with a temporary one the manager reads out once.
     *
     * The screen shows it in the same response and drops it on the next action: there is
     * no stored copy to come back for, so a manager who loses it resets again.
     */
    public function resetMemberPassword(string $membershipId, ProviderStaff $staff): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        if (! $this->claimOnce('reset-password-'.$membershipId)) {
            return;
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $result = $staff->resetPassword($this->provider, $membershipId, (string) $user->id);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        $this->resetFor = [
            'membership_id' => $membershipId,
            'name' => (string) ($result['member']['user']['name'] ?? ''),
            'password' => $result['temporary_password'],
        ];

        $this->notice = __('app.admin.password_reset');
    }

    public function dismissReset(): void
    {
        $this->resetFor = null;
    }

    /**
     * Opening a member for correction reads the row first, so the form starts from what
     * the clinic has now rather than from what a stale page showed.
     */
    public function startEdit(string $membershipId, ProviderStaff $staff): void
    {
        $member = $staff->member($this->provider, $membershipId);

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;
        $this->confirmingSuspend = null;

        $this->editing = $membershipId;
        $this->editName = (string) ($member['user']['name'] ?? '');
        $this->editEmail = (string) ($member['user']['email'] ?? '');
        $this->editLicense = (string) ($member['license'] ?? '');
        $this->editCapabilities = array_values(array_map('strval', (array) ($member['capabilities'] ?? [])));
    }

    public function cancelEdit(): void
    {
        $this->editing = null;
        $this->editCapabilities = [];
        $this->resetValidation();
    }

    public function saveEdit(ProviderStaff $staff): void
    {
        if (! $this->claimOnce('edit-member')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        if ($this->editing === null) {
            return;
        }

        $this->validate([
            'editName' => ['required', 'string', 'min:2', 'max:255'],
            'editEmail' => ['required', 'string', 'email:rfc', 'max:254'],
            'editLicense' => ['nullable', 'string', 'digits_between:4,60'],
        ]);

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $before = $staff->member($this->provider, $this->editing);
        $license = trim($this->editLicense);

        // Your own grants are not yours to change: the service refuses it, so the screen
        // does not send them and a manager can still correct their own name.
        $isSelf = (string) ($before['user']['id'] ?? '') === (string) $user->id;

        $attributes = [
            'name' => $this->editName,
            'email' => $this->editEmail,
            'license' => $license === '' ? null : $license,
        ];

        if (! $isSelf) {
            $attributes['capabilities'] = array_values(array_unique($this->editCapabilities));
        }

        try {
            $staff->update($this->provider, $this->editing, (string) $user->id, $attributes);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        (new AuditLog)->record(
            $this->provider,
            (string) $user->id,
            null,
            'member.updated',
            'provider_membership',
            $this->editing,
            ['user' => $before['user'] ?? [], 'license' => $before['license'] ?? null],
            ['user' => ['name' => $this->editName, 'email' => Str::lower(trim($this->editEmail))], 'license' => $license === '' ? null : $license],
        );

        $this->editing = null;
        $this->notice = __('app.admin.member_saved');
    }

    /**
     * Suspension asks first: the second click is the manager saying they meant it.
     */
    public function askSuspend(string $membershipId, ProviderStaff $staff): void
    {
        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;
        $this->editing = null;
        $this->suspendInfo = $staff->upcomingAppointments($this->provider, $membershipId);
        $this->confirmingSuspend = $membershipId;
    }

    public function cancelSuspend(): void
    {
        $this->confirmingSuspend = null;
        $this->suspendInfo = [];
    }

    public function suspendMember(ProviderStaff $staff): void
    {
        if (! $this->claimOnce('suspend-member')) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        $membershipId = $this->confirmingSuspend;
        $this->confirmingSuspend = null;

        if ($membershipId === null) {
            return;
        }

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $member = $staff->member($this->provider, $membershipId);

        // Locking yourself out is not a step-down the screen takes for you: another
        // supervisor does it, so the clinic always has someone who can undo it.
        if ((string) ($member['user']['id'] ?? '') === (string) $user->id) {
            $this->refusal = __('app.admin.member_refusals.self_suspend');

            return;
        }

        try {
            $staff->suspend($this->provider, $membershipId, (string) $user->id);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        // The visits stay confirmed and the doctor stops taking new ones, so every patient
        // with a visit ahead of them is told to pick another time instead of discovering a
        // cancelled appointment.
        foreach ($this->suspendInfo as $visit) {
            $patientUserId = (string) DB::table('appointments as a')
                ->join('patients as p', 'p.id', '=', 'a.patient_id')
                ->where('a.id', (string) $visit['id'])
                ->value('p.user_id');

            if ($patientUserId !== '') {
                Outbox::recordNeedsReschedule($this->provider, (string) $visit['id'], $patientUserId, (string) $visit['starts_at']);
            }
        }

        $moved = count($this->suspendInfo);
        $this->suspendInfo = [];

        (new AuditLog)->record(
            $this->provider,
            (string) $user->id,
            null,
            'member.suspended',
            'provider_membership',
            $membershipId,
            ['status' => 'active'],
            ['status' => 'suspended', 'upcoming_visits' => $moved],
        );

        $this->notice = $moved === 0
            ? __('app.admin.member_suspended')
            : __('app.admin.member_suspended_with_visits', ['count' => $moved]);
    }

    public function activateMember(string $membershipId, ProviderStaff $staff): void
    {
        if (! $this->claimOnce('activate-member-'.$membershipId)) {
            return;
        }

        $this->notice = null;
        $this->refusal = null;
        $this->resetFor = null;

        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $staff->activate($this->provider, $membershipId, (string) $user->id);
        } catch (StaffRefused $refused) {
            $this->refusal = __('app.admin.member_refusals.'.$refused->reason);

            return;
        }

        (new AuditLog)->record(
            $this->provider,
            (string) $user->id,
            null,
            'member.activated',
            'provider_membership',
            $membershipId,
            ['status' => 'suspended'],
            ['status' => 'active'],
        );

        $this->notice = __('app.admin.member_activated');
    }

    public function saveLogo(): void
    {
        if (! $this->claimOnce('save-logo')) {
            return;
        }

        $this->validate(['logo' => ['required', 'image', 'max:2048']]);
        $this->notice = null;
        $this->resetFor = null;

        if ($this->logo === null) {
            return;
        }

        // The bytes go in the row, not on the disk: the disk this runs on keeps neither
        // the file nor a public path to it, and the logo has to survive a deploy.
        $bytes = (string) file_get_contents($this->logo->getRealPath());
        $now = now();

        DB::table('provider_logos')->updateOrInsert(
            ['provider_id' => $this->provider],
            [
                'id' => (string) Str::uuid(),
                'mime_type' => (string) $this->logo->getMimeType(),
                'byte_size' => strlen($bytes),
                'bytes_base64' => base64_encode($bytes),
                'checksum' => hash('sha256', $bytes),
                'updated_at' => $now,
                'created_at' => $now,
            ],
        );

        $this->logo = null;
        $this->notice = __('app.admin.logo_saved');
    }

    /**
     * Whether this doctor profile is one of this clinic's doctors.
     *
     * The form names a profile id, and a browser can name any id it likes: the answer is
     * the membership, not the field.
     */
    private function isOwnDoctor(string $doctorProfileId): bool
    {
        return DB::table('doctor_profiles')
            ->where('id', $doctorProfileId)
            ->whereIn('user_id', DB::table('provider_memberships')
                ->where('provider_id', $this->provider)
                ->select('user_id'))
            ->exists();
    }

    /**
     * The services this clinic can link a doctor to at the branch the form names.
     *
     * Each one carries the price and the length the clinic already set for it, so the
     * form opens with real numbers instead of empty boxes, and whether the doctor is
     * already linked to it - the answer the whole-branch press skips.
     *
     * @return array<int, array{id: string, name: string, price_input: string, price: string, duration: int, linked: bool}>
     */
    private function linkableServices(): array
    {
        $rows = DB::table('provider_services')
            ->where('provider_id', $this->provider)
            ->where('status', 'active')
            ->orderBy('service_code')
            ->get(['id', 'name_ar', 'default_duration_minutes', 'list_price_minor', 'currency']);

        $linked = [];

        if ($this->offeringDoctor !== '' && $this->offeringBranch !== '') {
            $linked = DB::table('doctor_service_branches')
                ->where('provider_id', $this->provider)
                ->where('doctor_profile_id', $this->offeringDoctor)
                ->where('branch_id', $this->offeringBranch)
                ->pluck('provider_service_id')
                ->map(static fn (mixed $id): string => (string) $id)
                ->all();
        }

        $services = [];

        foreach ($rows as $row) {
            /** @var array<string, mixed> $data */
            $data = (array) $row;
            $minor = $data['list_price_minor'] === null ? 0 : (int) $data['list_price_minor'];
            $currency = (string) ($data['currency'] ?? 'EGP');

            $services[] = [
                'id' => (string) $data['id'],
                'name' => (string) $data['name_ar'],
                'price_input' => number_format($minor / 100, 2, '.', ''),
                'price' => number_format($minor / 100, 2).' '.$currency,
                'duration' => (int) $data['default_duration_minutes'],
                'linked' => in_array((string) $data['id'], $linked, true),
            ];
        }

        return $services;
    }

    /**
     * Which of the four groups a member is read under.
     *
     * The role decides first, so a supervisor who also holds a clinical grant is still
     * management; a booking employee is read by the title the clinic typed, and one
     * without a title is on the desk, which is what the form's default says.
     *
     * @param  array<string, mixed>  $member
     */
    private function groupOf(array $member): string
    {
        $roles = (array) ($member['roles'] ?? []);

        if (in_array('provider_supervisor', $roles, true)) {
            return 'management';
        }

        if (in_array('doctor', $roles, true)) {
            return 'doctor';
        }

        $title = mb_strtolower(trim((string) ($member['job_title'] ?? '')));

        if ($title !== '' && in_array($title, ['كول سنتر', 'كولسنتر', 'call center', 'call centre'], true)) {
            return 'call_center';
        }

        return 'reception';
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

        // What the clinic charges is on the offering, not on the service: a service
        // priced once for every doctor shows one number, one priced differently shows
        // the range, and one nobody offers yet shows nothing at all.
        $offeringPrices = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->whereIn('status', ['active', 'paused'])
            ->groupBy('provider_service_id')
            ->selectRaw('provider_service_id, min(price_minor) as low_price, max(price_minor) as high_price, min(currency) as currency')
            ->get()
            ->mapWithKeys(static function (object $row): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;

                return [(string) $data['provider_service_id'] => [
                    'low' => (int) $data['low_price'],
                    'high' => (int) $data['high_price'],
                    'currency' => (string) $data['currency'],
                ]];
            })
            ->all();

        $services = DB::table('provider_services')
            ->where('provider_id', $this->provider)
            ->orderBy('service_code')
            ->get([
                'id', 'service_code', 'name_ar', 'name_en', 'default_duration_minutes', 'status',
                'kind', 'default_sessions', 'list_price_minor', 'currency',
            ])
            ->map(static function (object $row) use ($offeringPrices): array {
                /** @var array<string, mixed> $data */
                $data = (array) $row;
                $id = (string) $data['id'];
                $price = null;

                if ($data['list_price_minor'] !== null) {
                    $price = number_format(((int) $data['list_price_minor']) / 100, 2).' '.((string) $data['currency']);
                } elseif (isset($offeringPrices[$id])) {
                    $offering = $offeringPrices[$id];
                    $low = number_format($offering['low'] / 100, 2);
                    $price = $offering['low'] === $offering['high']
                        ? $low.' '.$offering['currency']
                        : $low.' – '.number_format($offering['high'] / 100, 2).' '.$offering['currency'];
                }

                return [
                    'id' => $id,
                    'code' => (string) $data['service_code'],
                    'name_ar' => (string) $data['name_ar'],
                    'name_en' => (string) $data['name_en'],
                    'duration' => (int) $data['default_duration_minutes'],
                    'status' => (string) $data['status'],
                    'kind' => (string) $data['kind'],
                    'sessions' => $data['default_sessions'] === null ? null : (int) $data['default_sessions'],
                    'price' => $price,
                    'photo' => ServicePhoto::urlFor($id),
                ];
            })
            ->all();

        $specialties = DB::table('specialties')
            ->where('provider_id', $this->provider)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'is_active'])
            ->map(static fn (object $row): array => [
                'id' => (string) $row->id,
                'name' => (string) $row->name,
                'active' => (bool) $row->is_active,
            ])
            ->all();

        $members = (new ProviderStaff)->members($this->provider);

        // The team is one list in categories: the manager narrows it to the doctors, the
        // desk or the supervisors instead of reading every name to find one.
        $teamCounts = ['all' => count($members)];

        foreach ($members as $member) {
            foreach ($member['roles'] as $role) {
                $teamCounts[$role] = ($teamCounts[$role] ?? 0) + 1;
            }
        }

        // Which branch each person works in, read once for the whole table.
        $branchNames = DB::table('branches')
            ->where('provider_id', $this->provider)
            ->pluck('name', 'id')
            ->all();

        $teamBranches = [];

        if ($members !== []) {
            $assignments = DB::table('provider_role_assignments')
                ->where('provider_id', $this->provider)
                ->where('status', 'active')
                ->whereNotNull('branch_id')
                ->get(['membership_id', 'branch_id']);

            foreach ($assignments as $assignment) {
                /** @var array<string, mixed> $data */
                $data = (array) $assignment;
                $membershipId = (string) $data['membership_id'];
                $branchId = (string) $data['branch_id'];

                $name = $branchNames[$branchId] ?? null;

                if ($name !== null && ! isset($teamBranches[$membershipId])) {
                    $teamBranches[$membershipId] = (string) $name;
                }
            }
        }

        $team = $this->teamFilter === 'all'
            ? $members
            : array_values(array_filter(
                $members,
                fn (array $member): bool => in_array($this->teamFilter, $member['roles'], true),
            ));

        // The filtered list, read as the groups a clinic talks in: the doctors, the desk,
        // the call centre, and the people who run it. A group with nobody in it is not
        // drawn at all.
        $grouped = [];

        foreach ($team as $member) {
            $grouped[$this->groupOf($member)][] = $member;
        }

        $teamGroups = [];

        foreach (['doctor', 'reception', 'call_center', 'management'] as $groupKey) {
            if (($grouped[$groupKey] ?? []) !== []) {
                $teamGroups[$groupKey] = $grouped[$groupKey];
            }
        }

        // The doctors the form may name, and whether each one is on the marketplace at all.
        $doctorProfiles = DB::table('doctor_profiles')
            ->whereIn('user_id', array_map(
                static fn (array $member): string => (string) $member['user']['id'],
                $members,
            ))
            ->pluck('id', 'user_id')
            ->all();

        $linkedDoctors = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->pluck('doctor_profile_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        $doctorChoices = [];
        $doctorLinks = [];

        foreach ($members as $member) {
            if (! in_array('doctor', (array) $member['roles'], true)) {
                continue;
            }

            $profileId = $doctorProfiles[(string) $member['user']['id']] ?? null;

            if (! is_string($profileId)) {
                continue;
            }

            $linked = in_array($profileId, $linkedDoctors, true);
            $doctorLinks[(string) $member['membership_id']] = ['profile' => $profileId, 'linked' => $linked];
            $doctorChoices[] = [
                'profile_id' => $profileId,
                'name' => (string) $member['user']['name'],
                'linked' => $linked,
            ];
        }

        $servicesLinked = DB::table('doctor_service_branches')
            ->where('provider_id', $this->provider)
            ->pluck('provider_service_id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->unique()
            ->all();

        $linkable = $this->linkableServices();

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
            'specialties' => $specialties,
            'members' => $members,
            'team' => $team,
            'teamGroups' => $teamGroups,
            'teamCounts' => $teamCounts,
            'teamBranches' => $teamBranches,
            'teamFilter' => $this->teamFilter,
            'offerings' => $offerings,
            'doctorChoices' => $doctorChoices,
            'doctorLinks' => $doctorLinks,
            'servicesLinked' => $servicesLinked,
            'linkable' => $linkable,
            'section' => $this->section,
            'sectionHeading' => $this->sectionHeading(),
        ]);
    }
}
