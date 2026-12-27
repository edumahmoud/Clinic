<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * A new installation, from an empty database to a finished visit.
 *
 * The product is sold more than once, and every sale starts with nothing: no account, no
 * centre, no branch, no service, no doctor, no week. This walks the whole path the way the
 * person who bought it walks it - the setup door, the centre, the branch, the doctor, a
 * service with a price and a letter, a published week, a booking at the desk, a booking
 * from the app, the confirmation call, the door, the money, the visit, the reports - and
 * fails the build on the first step that does not work.
 *
 * Every step asserts a fact the step was supposed to create, not that a request answered
 * 200: a 201 with no row behind it is the failure this test exists to catch.
 */
final class InstallFromScratchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A test that builds «today» and then reads it back owns the clock. The API
        // answers the day in the branch's timezone, and between midnight and two in the
        // morning in Cairo that day is not the UTC one the fixture wrote - so the visit
        // was created for one day and looked for in another. A fixed midday instant keeps
        // the two in agreement whatever hour the suite happens to run at.
        // Both clocks: `now()` is the mutable one the fixtures write with, and the
        // controller asks the immutable one for the day it is answering about. Pinning
        // one and not the other leaves the visit on one day and the question on another.
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00', 'UTC'));
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-27 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CarbonImmutable::setTestNow();

        parent::tearDown();
    }

    private string $token = '';

    public function test_a_new_installation_goes_from_nothing_to_a_finished_visit(): void
    {
        // ── 1. the first account, from the setup door ────────────────────────────────
        $setup = $this->postJson('/api/v1/setup/admin', [
            'name' => 'مدير المركز',
            'email' => 'owner@newclinic.test',
            'password' => 'OwnerPass123',
        ])->assertCreated();

        $this->assertSame(1, DB::table('users')->count(), 'the setup door made exactly one account');
        $this->assertSame('owner@newclinic.test', DB::table('users')->value('email'));

        $owner = (string) DB::table('users')->value('id');
        $this->signIn($owner);

        // ── 2. the centre ────────────────────────────────────────────────────────────
        $provider = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'مركز جديد للاختبار',
            'display_name' => 'مركز جديد',
            'country_code' => 'EG',
            'default_currency' => 'EGP',
        ])->assertCreated()->assertJsonPath('membership.role', 'provider_supervisor')->json('provider.id');

        // Nobody is above a centre: it opens the moment it is made.
        $this->assertSame('active', DB::table('providers')->where('id', $provider)->value('status'), 'a new centre is open');

        // ── 3. a branch ──────────────────────────────────────────────────────────────
        $branch = (string) $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'main',
            'name' => 'الفرع الرئيسي',
            'city' => 'القاهرة',
            'timezone' => 'Africa/Cairo',
        ])->assertCreated()->json('branch_id');

        $this->assertSame(1, DB::table('branches')->where('provider_id', $provider)->count(), 'the branch exists');

        // ── 4. a doctor ──────────────────────────────────────────────────────────────
        $doctorUser = $this->postJson("/api/v1/providers/{$provider}/members", [
            'name' => 'د. تجربة',
            'email' => 'doctor@newclinic.test',
            'password' => 'DoctorPass123',
            'role' => 'doctor',
            'branch_id' => $branch,
        ])->assertCreated()->json('membership_id');

        $this->assertNotNull($doctorUser, 'the doctor was added as a member');

        $doctor = (string) DB::table('doctor_affiliations')->where('provider_id', $provider)->value('doctor_profile_id');
        $this->assertNotSame('', $doctor, 'adding a doctor made his profile');
        $this->assertSame(1, DB::table('doctor_affiliations')->where('provider_id', $provider)->where('doctor_profile_id', $doctor)->count());

        // ── 5. a service with a letter and a price ───────────────────────────────────
        $service = (string) $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'consult',
            'name_ar' => 'كشف',
            'name_en' => 'Consultation',
            'booking_letter' => 'C',
            'default_duration_minutes' => 30,
        ])->assertCreated()->json('service_id');

        $offering = (string) $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'branch_id' => $branch,
            'doctor_profile_id' => $doctor,
            'provider_service_id' => $service,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'egp',
            'collection_policy' => 'pay_at_clinic',
        ])->assertCreated()->json('offering_id');

        $this->assertSame(25000, (int) DB::table('doctor_service_branches')->where('id', $offering)->value('price_minor'), 'the price is on the offering');

        // ── 6. a published week, and the slots it generates ──────────────────────────
        $rules = [];

        foreach ([0, 1, 2, 3, 4, 5, 6] as $weekday) {
            $rules[] = ['weekday' => $weekday, 'local_start' => '09:00', 'local_end' => '12:00'];
        }

        $this->postJson("/api/v1/providers/{$provider}/offerings/{$offering}/schedule", [
            'timezone' => 'Africa/Cairo',
            'rules' => $rules,
        ])->assertCreated();

        $this->assertTrue(
            DB::table('doctor_schedules')->where('provider_id', $provider)->where('status', 'published')->exists(),
            'the week is published',
        );

        $from = now()->addDay()->toDateString();
        $to = now()->addDays(4)->toDateString();

        $this->postJson("/api/v1/providers/{$provider}/offerings/{$offering}/slots", ['from' => $from, 'to' => $to])->assertOk();

        $this->assertGreaterThan(0, DB::table('appointment_slots')->where('offering_id', $offering)->count(), 'the week produced slots to book');

        // ── 7. a patient, booked at the desk ─────────────────────────────────────────
        $patient = (string) $this->postJson("/api/v1/providers/{$provider}/patients", [
            'display_name' => 'مريض جديد',
            'phone' => '+201000000777',
        ])->assertCreated()->json('patient.id');

        $this->assertNotSame('', $patient, 'the desk registered the patient');

        $firstSlot = (string) DB::table('appointment_slots')->where('offering_id', $offering)->where('status', 'open')->orderBy('starts_at')->value('id');

        $deskBooking = $this->postJson("/api/v1/providers/{$provider}/appointments", [
            'slot_id' => $firstSlot,
            'patient_id' => $patient,
        ], ['Idempotency-Key' => 'install-desk-'.Str::uuid()])->assertCreated();

        $deskVisit = (string) ($deskBooking->json('appointment_id') ?? $deskBooking->json('id'));
        $this->assertNotSame('', $deskVisit, 'the desk booking exists');

        $reference = (string) DB::table('appointments')->where('id', $deskVisit)->value('booking_reference');
        $this->assertStringStartsWith('C-', $reference, 'the booking number starts with the service letter');

        // ── 8. a booking from the app ────────────────────────────────────────────────
        $appSlot = (string) DB::table('appointment_slots')
            ->where('offering_id', $offering)
            ->where('status', 'open')
            ->where('id', '!=', $firstSlot)
            ->orderBy('starts_at')
            ->value('id');

        $this->assertNotSame('', $appSlot, 'the published week has a second slot for the app');

        // A second person books from their own phone: the app's booking is the patient's
        // own account taking a slot, not the desk taking one for them.
        $appPatient = (string) $this->postJson("/api/v1/providers/{$provider}/patients", [
            'display_name' => 'مريضة من التطبيق',
            'phone' => '+201000000778',
        ])->assertCreated()->json('patient.id');

        // The app books as the patient's own account, which is who the phone belongs to.
        // The phone code that makes that account is the app's own door and is tested
        // there; here the account is made and the booking goes through the same route the
        // app calls.
        $patientUser = $this->patientAccount($appPatient, '+201000000778');

        $this->app['auth']->forgetGuards();
        $this->withToken($patientUser);

        $appBooking = $this->postJson('/api/v1/appointments', [
            'slot_id' => $appSlot,
            'patient_id' => $appPatient,
        ], ['Idempotency-Key' => 'install-app-'.Str::uuid()])->assertCreated();

        $this->app['auth']->forgetGuards();
        $this->withToken($this->token);

        $appVisit = (string) ($appBooking->json('appointment_id') ?? $appBooking->json('id'));
        $this->assertNotSame('', $appVisit, 'the app booking exists');

        // ── 9. the confirmation call ─────────────────────────────────────────────────
        // The call is for the booking the patient made himself: one the desk took in
        // person was never a phone booking and stays محجوز, which is the product's rule.
        // The claim is what puts a call in somebody's hands, and it is only owed when
        // nobody holds it.
        if (DB::table('appointments')->where('id', $appVisit)->value('confirmation_owner_user_id') === null) {
            $this->postJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/claim")->assertOk();
        }

        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/confirm-booking")
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed');

        $this->assertSame('confirmed', DB::table('appointments')->where('id', $appVisit)->value('confirmation_state'));

        // ── 10. the door: the patient arrived ────────────────────────────────────────
        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/check-in")->assertOk();
        $this->assertSame('checked_in', DB::table('appointments')->where('id', $appVisit)->value('status'), 'the patient is in');

        // ── 11. the money ────────────────────────────────────────────────────────────
        $obligation = (string) $this->getJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/obligation")
            ->assertOk()
            ->json('obligation.id');

        $this->assertNotSame('', $obligation, 'the visit owes something before it starts');

        $this->postJson("/api/v1/providers/{$provider}/obligations/{$obligation}/payments", [
            'amount_minor' => 25000,
            'method' => 'cash',
        ], ['Idempotency-Key' => 'install-pay-'.Str::uuid()])->assertSuccessful();

        $this->assertSame(25000, (int) DB::table('payment_transactions')
            ->where('obligation_id', $obligation)
            ->where('type', 'payment')
            ->sum('amount_minor'), 'the cash is on the ledger');

        // ── 12. the visit: started, finished ─────────────────────────────────────────
        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/start")->assertOk();
        $this->assertSame('in_progress', DB::table('appointments')->where('id', $appVisit)->value('status'), 'the doctor started');

        $this->postJson("/api/v1/providers/{$provider}/appointments/{$appVisit}/complete")->assertOk();
        $this->assertSame('completed', DB::table('appointments')->where('id', $appVisit)->value('status'), 'the visit is finished');

        // ── 13. the reports read what happened ───────────────────────────────────────
        $day = DB::table('appointments')->where('id', $appVisit)->value('starts_at');
        $date = substr((string) $day, 0, 10);

        $dayList = $this->getJson("/api/v1/providers/{$provider}/appointments?from={$date}&to={$date}")->assertOk();
        $this->assertNotNull(
            collect($dayList->json('data'))->firstWhere('id', $appVisit),
            'the finished visit is on its day',
        );

        // The money was taken today, whatever day the visit is for: the report counts
        // ledger entries in the range it is asked about.
        $paidOn = now()->toDateString();
        $revenue = $this->getJson("/api/v1/providers/{$provider}/reports/revenue?from={$paidOn}&to={$paidOn}")->assertOk();
        $totals = (array) $revenue->json('totals');

        // The report totals are per currency, read from the ledger: the cash the desk took
        // is what it says was collected.
        $this->assertNotEmpty($totals, 'the report has a total');
        $this->assertSame(25000, (int) ($totals[0]['collected_minor'] ?? 0), 'the money is in the report');
        $this->assertSame(25000, (int) ($totals[0]['net_minor'] ?? 0), 'nothing was refunded');

        // ── 14. the catalogue the console's setup list reads ─────────────────────────
        $catalogue = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk();
        $this->assertNotEmpty($catalogue->json('doctors'), 'the doctor is in the catalogue');
        $this->assertNotEmpty($catalogue->json('offerings'), 'the offering is in the catalogue');
        $this->assertTrue((bool) $catalogue->json('has_week'), 'the week is published as the setup list asks');
    }

    public function test_the_smoke_command_walks_the_same_installation(): void
    {
        // The command the owner runs by hand on an empty database. It goes through the same
        // HTTP routes, so a green run here is a green run there.
        // Artisan::call + Artisan::output is the pair that keeps the command's words; the
        // command stops at the first step that does not work and names it, so its output is
        // the failure message.
        $code = Artisan::call('install:smoke', ['--email' => 'smoke@install.test']);
        $output = Artisan::output();

        $this->assertSame(0, $code, $output);

        $this->assertSame(1, DB::table('providers')->count(), 'the run left exactly one centre');
        $this->assertSame('active', DB::table('providers')->value('status'));
    }

    /** The account a patient's phone carries, with the token the app would hold. */
    private function patientAccount(string $patient, string $phone): string
    {
        $userId = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $userId,
            'name' => 'مريضة من التطبيق',
            'phone' => $phone,
            'phone_verified_at' => now(),
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('patients')->where('id', $patient)->update(['user_id' => $userId]);

        return (string) User::query()->findOrFail($userId)->createToken('install-app')->plainTextToken;
    }

    private function signIn(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();
        $this->token = (string) $user->createToken('install-from-scratch')->plainTextToken;
        $this->withToken($this->token);
    }
}
