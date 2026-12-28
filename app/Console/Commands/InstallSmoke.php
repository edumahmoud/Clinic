<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Support\DayBounds;
use Illuminate\Console\Command;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A whole new installation, walked by hand on an empty database.
 *
 * The product is sold more than once, and every sale starts with nothing. This runs the
 * path the person who bought it runs - the setup door, the centre, the branch, the doctor,
 * a service with a price and a letter, a published week, a booking at the desk, a booking
 * from the app, the confirmation call, the door, the money, the visit, the reports - through
 * the same HTTP routes a browser uses, and prints one line per step.
 *
 * It is for an empty database, and it says so rather than half-running on a live one: the
 * setup door creates the deployment's first account and refuses the second, so a run that
 * started there would fail at step one and leave nothing behind.
 */
final class InstallSmoke extends Command
{
    protected $signature = 'install:smoke {--email=owner@install.test : The account the run creates}';

    protected $description = 'Walk a whole new installation on an empty database, step by step';

    /** @var array<int, array{step: string, ok: bool, detail: string}> */
    private array $results = [];

    private string $token = '';

    public function handle(Kernel $kernel): int
    {
        if (DB::table('users')->exists()) {
            $this->error('This database already has an account. install:smoke runs on an empty one.');

            return self::FAILURE;
        }

        $this->line('install:smoke — a new installation, from nothing');

        // 1. the first account
        $setup = $this->call_($kernel, 'POST', '/api/v1/setup/admin', [
            'name' => 'صاحب المركز',
            'email' => (string) $this->option('email'),
            'password' => 'OwnerPass123',
        ]);

        if (! $this->record('the first account', $setup['status'] === 201 && ($setup['body']['token'] ?? null) !== null, 'setup door')) {
            return $this->finish();
        }

        $this->token = (string) $setup['body']['token'];

        // 2. the centre
        $centre = $this->call_($kernel, 'POST', '/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'مركز تجربة الإعداد',
            'display_name' => 'مركز تجربة الإعداد',
            'country_code' => 'EG',
            'default_currency' => 'EGP',
        ]);
        $provider = (string) ($centre['body']['provider']['id'] ?? '');

        if (! $this->record('the centre', $centre['status'] === 201 && $provider !== ''
            && DB::table('providers')->where('id', $provider)->value('status') === 'active', 'open at once, no approval')) {
            return $this->finish();
        }

        // 3. a branch
        $branch = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/branches", [
            'code' => 'main', 'name' => 'الفرع الرئيسي', 'city' => 'القاهرة', 'timezone' => 'Africa/Cairo',
        ]);
        $branchId = (string) ($branch['body']['branch_id'] ?? '');

        if (! $this->record('the branch', $branch['status'] === 201 && $branchId !== '', 'one branch')) {
            return $this->finish();
        }

        // 4. a doctor
        $member = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/members", [
            'name' => 'د. تجربة', 'email' => 'doctor@install.test', 'password' => 'DoctorPass123',
            'role' => 'doctor', 'branch_id' => $branchId,
        ]);
        $doctor = (string) (DB::table('doctor_affiliations')->where('provider_id', $provider)->value('doctor_profile_id') ?? '');

        if (! $this->record('the doctor', $member['status'] === 201 && $doctor !== '', 'member and profile')) {
            return $this->finish();
        }

        // 5. a service with a letter and a price
        $service = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/services", [
            'service_code' => 'consult', 'name_ar' => 'كشف', 'name_en' => 'Consultation',
            'booking_letter' => 'C', 'default_duration_minutes' => 30,
        ]);
        $serviceId = (string) ($service['body']['service_id'] ?? '');

        $offering = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branchId, 'doctor_profile_id' => $doctor, 'provider_service_id' => $serviceId,
            'booking_mode' => 'instant', 'duration_minutes' => 30, 'price_minor' => 25000,
            'currency' => 'egp', 'collection_policy' => 'pay_at_clinic',
        ]);
        $offeringId = (string) ($offering['body']['offering_id'] ?? '');

        if (! $this->record('the service', $serviceId !== '' && $offeringId !== ''
            && (int) DB::table('doctor_service_branches')->where('id', $offeringId)->value('price_minor') === 25000, 'a letter and a price')) {
            return $this->finish();
        }

        // 6. a published week, and its slots
        $rules = [];

        foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
            $rules[] = ['weekday' => $weekday, 'local_start' => '09:00', 'local_end' => '12:00'];
        }

        $week = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/offerings/{$offeringId}/schedule", [
            'timezone' => 'Africa/Cairo', 'rules' => $rules,
        ]);

        $slots = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/offerings/{$offeringId}/slots", [
            'from' => now()->addDay()->toDateString(), 'to' => now()->addDays(4)->toDateString(),
        ]);

        if (! $this->record('the week', $week['status'] === 201
            && (int) DB::table('appointment_slots')->where('offering_id', $offeringId)->count() > 0, 'published, with slots')) {
            return $this->finish();
        }

        // 7. a patient and a booking at the desk
        $patient = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/patients", [
            'display_name' => 'مريض تجربة', 'phone' => '+201000000777',
        ]);
        $patientId = (string) ($patient['body']['patient']['id'] ?? '');

        // A slot that has not started: the API refuses a booking on one in the past, and the
        // published week can open before the walk runs.
        $slot = (string) (DB::table('appointment_slots')->where('offering_id', $offeringId)->where('status', 'open')->where('starts_at', '>', now())->orderBy('starts_at')->value('id') ?? '');

        $desk = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments", [
            'slot_id' => $slot, 'patient_id' => $patientId,
        ], 'install-desk-'.Str::uuid());

        $visit = (string) ($desk['body']['appointment_id'] ?? $desk['body']['id'] ?? '');
        $reference = (string) (DB::table('appointments')->where('id', $visit)->value('booking_reference') ?? '');

        if (! $this->record('a booking at the desk', $visit !== '' && str_starts_with($reference, 'C-'), 'reference '.$reference)) {
            return $this->finish();
        }

        // 8. a booking from the app
        $appSlot = (string) (DB::table('appointment_slots')->where('offering_id', $offeringId)
            ->where('status', 'open')->where('starts_at', '>', now())
            ->where('id', '!=', $slot)->orderBy('starts_at')->value('id') ?? '');

        // A second person books from their own phone: the app's booking is the patient's
        // own account taking a slot. The phone code that makes it is the app's own door;
        // here the account is made and the booking takes the route the app calls.
        $appPatient = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/patients", [
            'display_name' => 'مريضة من التطبيق', 'phone' => '+201000000778',
        ]);
        $appPatientId = (string) ($appPatient['body']['patient']['id'] ?? '');

        $owner = $this->token;
        $this->token = $this->patientToken($appPatientId);

        $app = $this->call_($kernel, 'POST', '/api/v1/appointments', [
            'slot_id' => $appSlot, 'patient_id' => $appPatientId,
        ], 'install-app-'.Str::uuid());

        $this->token = $owner;

        if (! $this->record('a booking from the app', $app['status'] === 201, 'the patient path — '.$app['status'].' '.json_encode($app['body'], JSON_UNESCAPED_UNICODE))) {
            return $this->finish();
        }

        // 9. the confirmation call
        // The call is for the booking the patient made himself: one the desk took in
        // person was never a phone booking and stays محجوز.
        $appVisit = (string) ($app['body']['appointment_id'] ?? $app['body']['id'] ?? '');

        if (DB::table('appointments')->where('id', $appVisit)->value('confirmation_owner_user_id') === null) {
            $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments/{$appVisit}/claim");
        }
        $confirm = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments/{$appVisit}/confirm-booking");

        if (! $this->record('the confirmation call', ($confirm['body']['confirmation_state'] ?? '') === 'confirmed', 'confirmed')) {
            return $this->finish();
        }

        // 10. the door
        $checkIn = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments/{$appVisit}/check-in");

        if (! $this->record('the door', DB::table('appointments')->where('id', $appVisit)->value('status') === 'checked_in', 'the patient arrived')) {
            return $this->finish();
        }

        // 11. the money
        $obligation = $this->call_($kernel, 'GET', "/api/v1/providers/{$provider}/appointments/{$appVisit}/obligation");
        $obligationId = (string) ($obligation['body']['obligation']['id'] ?? '');

        $paid = $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/obligations/{$obligationId}/payments", [
            'amount_minor' => 25000, 'method' => 'cash',
        ], 'install-pay-'.Str::uuid());

        if (! $this->record('the money', in_array($paid['status'], [200, 201], true) && (int) DB::table('payment_transactions')
            ->where('obligation_id', $obligationId)->where('type', 'payment')->sum('amount_minor') === 25000, 'cash on the ledger')) {
            return $this->finish();
        }

        // 12. the visit
        $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments/{$appVisit}/start");
        $this->call_($kernel, 'POST', "/api/v1/providers/{$provider}/appointments/{$appVisit}/complete");

        if (! $this->record('the visit', DB::table('appointments')->where('id', $appVisit)->value('status') === 'completed', 'started and finished')) {
            return $this->finish();
        }

        // 13. the reports
        $date = substr((string) DB::table('appointments')->where('id', $appVisit)->value('starts_at'), 0, 10);
        $day = $this->call_($kernel, 'GET', "/api/v1/providers/{$provider}/appointments?from={$date}&to={$date}");
        // The report reads a day on the centre's clock, not UTC's, so the day comes from
        // the same place the list takes it: the branch's own timezone.
        $paidOn = now(DayBounds::zones($provider)[0])->format('Y-m-d');
        $revenue = $this->call_($kernel, 'GET', "/api/v1/providers/{$provider}/reports/revenue?from={$paidOn}&to={$paidOn}");

        // A plain walk over the rows: the answer is one id, and a collection here tells
        // the static analyser nothing about what the row is.
        $onTheDay = false;

        foreach ((array) ($day['body']['data'] ?? []) as $row) {
            if (is_array($row) && ($row['id'] ?? null) === $appVisit) {
                $onTheDay = true;

                break;
            }
        }

        $collected = (int) ($revenue['body']['totals'][0]['collected_minor'] ?? 0);

        if (! $this->record('the reports', $onTheDay && $revenue['status'] === 200 && $collected === 25000, 'the day and the money')) {
            return $this->finish();
        }

        // 14. the catalogue the console's setup list reads
        $catalogue = $this->call_($kernel, 'GET', "/api/v1/providers/{$provider}/catalogue");

        $this->record('the setup list', ($catalogue['body']['has_week'] ?? false) === true
            && count($catalogue['body']['doctors'] ?? []) > 0
            && count($catalogue['body']['offerings'] ?? []) > 0, 'all four steps done');

        return $this->finish();
    }

    /** The account a patient's phone carries, and the token the app would hold. */
    private function patientToken(string $patient): string
    {
        $userId = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $userId,
            'name' => 'مريضة من التطبيق',
            'phone' => '+201000000778',
            'phone_verified_at' => now(),
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('patients')->where('id', $patient)->update(['user_id' => $userId]);

        return (string) User::query()->findOrFail($userId)->createToken('install-app')->plainTextToken;
    }

    /**
     * One call through the application's own HTTP stack: the same routes, middleware and
     * guards a browser goes through, without a server in the way.
     *
     * @param  array<string, mixed>  $payload
     * @return array{status: int, body: array<string, mixed>}
     */
    private function call_(Kernel $kernel, string $method, string $path, array $payload = [], ?string $idempotency = null): array
    {
        $server = [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
            'HTTP_AUTHORIZATION' => $this->token === '' ? '' : 'Bearer '.$this->token,
        ];

        if ($idempotency !== null) {
            $server['HTTP_IDEMPOTENCY_KEY'] = $idempotency;
        }

        // Every call is a new person or the same one again: the guards remember the token
        // they resolved last, so they are dropped before the next request is handled.
        app('auth')->forgetGuards();

        $request = Request::create($path, $method, [], [], [], $server, $payload === [] ? null : json_encode($payload));
        $response = $kernel->handle($request);
        $decoded = json_decode((string) $response->getContent(), true);

        return [
            'status' => $response->getStatusCode(),
            'body' => is_array($decoded) ? $decoded : [],
        ];
    }

    private function record(string $step, bool $ok, string $detail): bool
    {
        $this->results[] = ['step' => $step, 'ok' => $ok, 'detail' => $detail];
        $this->line(($ok ? '  ok   ' : '  FAIL ').$step.' — '.$detail);

        return $ok;
    }

    private function finish(): int
    {
        $failed = array_values(array_filter($this->results, static fn (array $row): bool => $row['ok'] === false));

        $this->newLine();

        if ($failed !== []) {
            $this->error('stopped at: '.$failed[0]['step']);

            return self::FAILURE;
        }

        $this->info('a whole installation: '.count($this->results).' steps, all of them worked.');

        return self::SUCCESS;
    }
}
