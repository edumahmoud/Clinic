<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Audit\AuditLog;
use App\Authorization\ProviderAccess;
use App\Models\User;
use App\Support\ShellContext;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The manager's offers: what is discounted, for whom, and until when.
 *
 * An offer is a rule about future prices. It is created here and applied at booking,
 * where the visit keeps the price it was sold for — so pausing an offer never rewrites
 * a receipt, and the log says who made it and when.
 */
#[Layout('components.layouts.app')]
final class OffersScreen extends Component
{
    public string $name = '';

    /** percent | amount */
    public string $kind = 'percent';

    public string $percent = '10';

    /** In whole pounds, converted to minor units on save. */
    public string $amount = '';

    /** all | service | doctor | branch */
    public string $scope = 'all';

    public string $service = '';

    public string $doctor = '';

    public string $branch = '';

    public string $startsAt = '';

    public string $endsAt = '';

    public string $maxUses = '';

    /** The two dates as the screen shows them: day/month/year, in the order the centre reads. */
    public string $startsOn = '';

    public string $endsOn = '';

    public ?string $notice = null;

    public ?string $refusal = null;

    public function mount(): void
    {
        $this->authorizeManager();
        $this->startsAt = CarbonImmutable::now('Africa/Cairo')->toDateString();
        $this->endsAt = CarbonImmutable::now('Africa/Cairo')->addMonth()->toDateString();
        $this->startsOn = self::shownDate($this->startsAt);
        $this->endsOn = self::shownDate($this->endsAt);
    }

    /**
     * A date as the screen shows it: day, month, year.
     *
     * A native date control is drawn in the browser's own language, which put
     * MM/DD/YYYY in front of an Arabic centre. The field is text, so the order the
     * centre reads is the order it sees.
     */
    public static function shownDate(string $iso): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $iso);

        return $date === false ? '' : $date->format('d/m/Y');
    }

    /** Day/month/year as typed, an ISO date accepted too, or null when it is not a date. */
    public static function readDate(string $text): ?string
    {
        $text = trim($text);

        if ($text === '') {
            return null;
        }

        foreach (['!d/m/Y', '!d-m-Y', '!Y-m-d'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $text);

            if ($date === false) {
                continue;
            }

            $problems = DateTimeImmutable::getLastErrors();

            if (is_array($problems) && ($problems['warning_count'] > 0 || $problems['error_count'] > 0)) {
                continue;
            }

            return $date->format('Y-m-d');
        }

        return null;
    }

    public function updatedStartsOn(string $value): void
    {
        $this->startsAt = self::readDate($value) ?? '';

        $this->noteUnreadableDate('startsOn', $value);
    }

    public function updatedEndsOn(string $value): void
    {
        $this->endsAt = self::readDate($value) ?? '';

        $this->noteUnreadableDate('endsOn', $value);
    }

    private function noteUnreadableDate(string $field, string $value): void
    {
        if (trim($value) === '' || self::readDate($value) !== null) {
            $this->resetErrorBag($field);

            return;
        }

        $this->addError($field, __('app.offers.date_invalid'));
    }

    public function create(): void
    {
        $providerId = $this->authorizeManager();

        $this->notice = null;
        $this->refusal = null;

        $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:percent,amount'],
            'percent' => ['required_if:kind,percent', 'nullable', 'integer', 'min:1', 'max:99'],
            'amount' => ['required_if:kind,amount', 'nullable', 'numeric', 'min:1'],
            'scope' => ['required', 'in:all,service,doctor,branch'],
            'startsAt' => ['required', 'date'],
            'endsAt' => ['required', 'date', 'after:startsAt'],
            'maxUses' => ['nullable', 'integer', 'min:1'],
        ]);

        $id = (string) Str::uuid();

        DB::table('price_offers')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'name' => $this->name,
            'kind' => $this->kind,
            'percent_off' => $this->kind === 'percent' ? (int) $this->percent : null,
            'amount_off_minor' => $this->kind === 'amount' ? (int) round(((float) $this->amount) * 100) : null,
            'scope' => $this->scope,
            'provider_service_id' => $this->scope === 'service' && $this->service !== '' ? $this->service : null,
            'doctor_profile_id' => $this->scope === 'doctor' && $this->doctor !== '' ? $this->doctor : null,
            'branch_id' => $this->scope === 'branch' && $this->branch !== '' ? $this->branch : null,
            'starts_at' => CarbonImmutable::parse($this->startsAt, 'Africa/Cairo')->startOfDay()->utc()->toDateTimeString(),
            'ends_at' => CarbonImmutable::parse($this->endsAt, 'Africa/Cairo')->endOfDay()->utc()->toDateTimeString(),
            'max_uses' => $this->maxUses === '' ? null : (int) $this->maxUses,
            'used_count' => 0,
            'status' => 'active',
            'created_by_user_id' => $this->userId(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        app(AuditLog::class)->record(
            $providerId,
            $this->userId(),
            'provider_supervisor',
            'pricing.offer_created',
            'price_offer',
            $id,
            [],
            ['name' => $this->name, 'kind' => $this->kind, 'scope' => $this->scope],
        );

        $this->notice = __('app.offers.created');
        $this->name = '';
        $this->amount = '';
        $this->maxUses = '';
    }

    public function toggle(string $id): void
    {
        $providerId = $this->authorizeManager();

        $status = DB::table('price_offers')->where('provider_id', $providerId)->where('id', $id)->value('status');

        if (! is_string($status)) {
            return;
        }

        $next = $status === 'active' ? 'paused' : 'active';

        DB::table('price_offers')->where('provider_id', $providerId)->where('id', $id)
            ->update(['status' => $next, 'updated_at' => now()]);
    }

    public function render(): mixed
    {
        $providerId = $this->authorizeManager();

        return view('livewire.offers-screen', [
            'offers' => DB::table('price_offers')
                ->where('provider_id', $providerId)
                ->orderByDesc('created_at')
                ->limit(50)
                ->get()
                ->all(),
            'services' => DB::table('provider_services')->where('provider_id', $providerId)->orderBy('name_ar')->get(['id', 'name_ar'])->all(),
            'doctors' => DB::table('doctor_service_branches as o')
                ->join('doctor_profiles as d', 'd.id', '=', 'o.doctor_profile_id')
                ->leftJoin('users as u', 'u.id', '=', 'd.user_id')
                ->where('o.provider_id', $providerId)
                ->distinct()
                ->get(['d.id', 'u.name'])
                ->all(),
            'branches' => DB::table('branches')->where('provider_id', $providerId)->orderBy('code')->get(['id', 'name'])->all(),
        ]);
    }

    private function authorizeManager(): string
    {
        $userId = $this->userId();
        $providerId = ShellContext::defaultProvider($userId);

        if ($providerId === null || ! (new ProviderAccess($userId))->hasRole($providerId, 'provider_supervisor')) {
            abort(403);
        }

        return $providerId;
    }

    private function userId(): string
    {
        $user = Auth::guard('web')->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return (string) $user->id;
    }
}
