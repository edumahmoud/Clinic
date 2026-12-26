<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Payments\ObligationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Every screen that says "saved" has to be telling the truth.
 *
 * The patient app reads the same database the centre writes to, so the test for a
 * write is not the toast: it is the row, and then the read the patient app makes of
 * that row through the API. Each check prints the table before and after, so a run
 * leaves evidence of what actually landed, not only a green tick.
 */
final class WritePathPersistenceTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PATIENT = '+201001234567';

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config([
            'services.authevo.key' => 'test-key',
            'deliveries.lazy_flush' => false,
            'patient_login.demo' => true,
            'patient_login.demo_phones' => self::PATIENT,
        ]);
    }

    /** The row as the table holds it, printed so the log carries the evidence. */
    private function show(string $label, string $table, array $where, array $columns): array
    {
        $row = DB::table($table)->where($where)->first($columns);
        $flat = $row === null ? ['row' => null] : array_map(
            static fn ($value): mixed => is_string($value) && strlen($value) > 60 ? substr($value, 0, 24).'…'.substr($value, -8) : $value,
            (array) $row,
        );

        fwrite(STDOUT, sprintf(
            "\n  [db] %-34s %-24s %s",
            $label,
            $table,
            json_encode($flat, JSON_UNESCAPED_UNICODE),
        ));

        return (array) $row;
    }

    private function png(string $suffix = 'one', int $side = 24): UploadedFile
    {
        return UploadedFile::fake()->image($suffix.'.png', $side, $side);
    }

    public function test_the_centre_settings_reach_the_row_and_the_public_read(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->show('before: centre', 'providers', ['id' => $provider], ['name_ar', 'slogan', 'brand_color', 'secondary_color']);
        $this->patchJson("/api/v1/providers/{$provider}", [
            'display_name' => 'مركز إتقان',
            'name_ar' => 'مركز إتقان',
            'slogan' => 'طب أسنان بلا عجلة',
            'brand_color' => '#579189',
            'secondary_color' => '#c98b4b',
        ])->assertOk();
        $after = $this->show('after: centre', 'providers', ['id' => $provider], ['name_ar', 'slogan', 'brand_color', 'secondary_color']);

        $this->assertSame('مركز إتقان', $after['name_ar']);
        $this->assertSame('#579189', $after['brand_color']);
        $this->assertSame('#c98b4b', $after['secondary_color']);

        // What the sign-in page and the patient app draw, from the same rows.
        $this->getJson('/api/v1/branding')->assertOk()
            ->assertJsonPath('name_ar', 'مركز إتقان')
            ->assertJsonPath('color', '#579189')
            ->assertJsonPath('secondary_color', '#c98b4b')
            ->assertJsonPath('slogan', 'طب أسنان بلا عجلة');
    }

    public function test_the_logo_is_bytes_in_a_row_with_a_public_address(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->assertNull($this->show('before: logo', 'provider_logos', ['provider_id' => $provider], ['checksum', 'byte_size'])['checksum'] ?? null);

        $this->postJson("/api/v1/providers/{$provider}/logo", ['logo' => $this->png('mark', 32)])
            ->assertOk();

        $logo = $this->show('after: logo', 'provider_logos', ['provider_id' => $provider], ['checksum', 'byte_size', 'mime_type']);
        $this->assertNotNull($logo['checksum']);

        // The public picture the app loads before anybody signs in.
        $this->get("/api/v1/providers/{$provider}/logo")->assertOk()->assertHeader('content-type', function_exists('imagewebp') ? 'image/webp' : 'image/png');
        $this->assertNotNull($this->getJson('/api/v1/branding')->json('logo_url'));
    }

    public function test_a_branch_is_a_row_the_patient_app_lists(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $created = $this->postJson("/api/v1/providers/{$provider}/branches", [
            'code' => 'ZAM', 'name' => 'فرع الزمالك', 'city' => 'Cairo', 'timezone' => 'Africa/Cairo',
        ])->assertCreated();
        $branch = (string) $created->json('branch_id');

        $row = $this->show('after: branch', 'branches', ['id' => $branch], ['code', 'name', 'city', 'timezone']);
        $this->assertSame('فرع الزمالك', $row['name']);

        $this->patchJson("/api/v1/providers/{$provider}/branches/{$branch}", ['name' => 'فرع الزمالك الجديد'])->assertOk();
        $this->assertSame('فرع الزمالك الجديد', $this->show('after: branch edit', 'branches', ['id' => $branch], ['name'])['name']);

        // The patient app's own branch list, from the row above.
        $this->authenticate($this->makeRegisteredPatient(self::PATIENT));
        $listed = $this->getJson("/api/v1/marketplace/providers/{$provider}/branches")->assertOk();
        $this->assertStringContainsString('فرع الزمالك الجديد', (string) json_encode($listed->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_doctor_and_a_service_and_their_pictures_reach_the_app(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $email = Str::lower(Str::random(6)).'@example.test';
        $added = $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => $email,
            'name' => 'د. سلمى فؤاد',
            'password' => 'TempPassword123!',
            'role' => 'doctor',
            'preset' => 'doctor',
            'capabilities' => ['clinical', 'booking'],
            // The clinic files the doctor under the number the syndicate gave them;
            // that is what makes the doctor's own profile exist.
            'syndicate_number' => '99112233',
        ])->assertCreated();
        $membership = (string) $added->json('membership_id');

        $this->show('after: membership', 'provider_memberships', ['id' => $membership], ['status', 'provider_id']);
        $doctorUser = (string) DB::table('provider_memberships')->where('id', $membership)->value('user_id');
        $this->show('after: doctor account', 'users', ['id' => $doctorUser], ['name', 'email']);

        // The face hangs on the doctor's profile, which adding a doctor created.
        $doctorProfile = (string) DB::table('doctor_profiles')->where('user_id', $doctorUser)->value('id');
        $this->show('after: doctor profile', 'doctor_profiles', ['id' => $doctorProfile], ['user_id', 'verification_status']);
        $this->makeAffiliation($provider, $doctorProfile);

        $this->postJson("/api/v1/providers/{$provider}/doctors/{$doctorProfile}/photo", ['photo' => $this->png('face', 48)])
            ->assertOk();
        $this->assertNotNull($this->show('after: doctor photo', 'user_avatars', ['user_id' => $doctorUser], ['checksum', 'mime_type'])['checksum'] ?? null);
        // The public face is addressed by the doctor's profile, which is the id the
        // patient app carries.
        $this->get("/api/v1/doctors/{$doctorProfile}/photo")->assertOk();

        // The screens draw the face from these two reads: the team list and the
        // catalogue. A list without the address drew initials where a photograph exists.
        $members = $this->getJson("/api/v1/providers/{$provider}/members")->assertOk()->json('data');
        $memberPhoto = null;

        foreach ((array) $members as $member) {
            if (((array) $member)['doctor_profile_id'] === $doctorProfile) {
                $memberPhoto = ((array) $member)['photo_url'];
            }
        }

        fwrite(STDOUT, "\n  [db] member photo_url               members payload          ".json_encode(['photo_url' => $memberPhoto]));

        $this->assertIsString($memberPhoto);
        $this->assertStringContainsString('/doctors/'.$doctorProfile.'/photo', $memberPhoto);

        $catalogue = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk()->json('doctors');
        $cataloguePhoto = null;

        foreach ((array) $catalogue as $row) {
            if (((array) $row)['id'] === $doctorProfile) {
                $cataloguePhoto = ((array) $row)['photo_url'];
            }
        }

        $this->assertIsString($cataloguePhoto);
        $this->assertStringContainsString('/doctors/'.$doctorProfile.'/photo', $cataloguePhoto);

        // Editing the doctor: the name, the licence and the speciality are written on
        // the member and on the doctor's own row, and the screens read them back.
        // The clinic's own speciality, made through the door the doctor form offers.
        $specialty = (string) $this->postJson("/api/v1/providers/{$provider}/specialties", ['name' => 'تقويم الأسنان'])
            ->assertCreated()
            ->json('specialty.id');

        $this->show('after: specialty', 'specialties', ['id' => $specialty], ['name', 'is_active']);

        // A second one of the same name is refused rather than doubled.
        $this->postJson("/api/v1/providers/{$provider}/specialties", ['name' => 'تقويم الأسنان'])->assertStatus(422);

        $this->show('before: doctor', 'users', ['id' => $doctorUser], ['name']);

        $this->patchJson("/api/v1/providers/{$provider}/members/{$membership}", [
            'name' => 'د. سلمى فؤاد علي',
            'license' => '44556677',
            'specialty_id' => $specialty,
        ])->assertOk();

        $this->assertSame('د. سلمى فؤاد علي', $this->show('after: doctor', 'users', ['id' => $doctorUser], ['name'])['name']);
        $this->assertSame('44556677', $this->show('after: doctor licence', 'doctor_profiles', ['id' => $doctorProfile], ['license_number'])['license_number']);
        $this->assertSame(
            $specialty,
            $this->show('after: doctor specialty', 'doctor_affiliations', ['provider_id' => $provider, 'doctor_profile_id' => $doctorProfile], ['specialty_id'])['specialty_id'],
        );

        // Reopening the doctor reads the change from the same two lists the screen uses.
        $reopened = $this->getJson("/api/v1/providers/{$provider}/members")->assertOk()->json('data');
        $name = null;

        foreach ((array) $reopened as $member) {
            if (((array) $member)['membership_id'] === $membership) {
                $name = ((array) $member)['user']['name'];
            }
        }

        $this->assertSame('د. سلمى فؤاد علي', $name);

        $afterEdit = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk()->json('doctors');
        $specialtyName = null;

        foreach ((array) $afterEdit as $row) {
            if (((array) $row)['id'] === $doctorProfile) {
                $specialtyName = ((array) $row)['specialty'];
            }
        }

        fwrite(STDOUT, "\n  [db] reopened doctor                catalogue                ".json_encode(['specialty' => $specialtyName], JSON_UNESCAPED_UNICODE));
        $this->assertSame('تقويم الأسنان', $specialtyName);

        // A service with its own picture.
        $service = (string) $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'clean', 'name_ar' => 'تنظيف الأسنان', 'name_en' => 'Cleaning', 'booking_letter' => 'C', 'default_duration_minutes' => 30,
        ])->assertCreated()->json('service_id');

        $this->assertSame('تنظيف الأسنان', $this->show('after: service', 'provider_services', ['id' => $service], ['name_ar'])['name_ar']);

        $this->postJson("/api/v1/providers/{$provider}/services/{$service}/photo", ['photo' => $this->png('service', 40)])
            ->assertOk();
        $this->assertNotNull($this->show('after: service photo', 'service_photos', ['provider_service_id' => $service], ['checksum'])['checksum'] ?? null);
        $this->get("/api/v1/services/{$service}/photo")->assertOk();

        // The service the clinic made for this doctor prices him: the chain the services
        // screen writes is the one the patient app reads.
        $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'doctor_profile_id' => $doctorProfile,
            'provider_service_id' => $service,
            'branch_id' => null,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 45000,
        ])->assertCreated();

        $offering = DB::table('doctor_service_branches')
            ->where('provider_id', $provider)
            ->where('provider_service_id', $service)
            ->where('doctor_profile_id', $doctorProfile)
            ->first(['price_minor', 'currency']);

        fwrite(STDOUT, "\n  [db] service price                  doctor_service_branches ".json_encode($offering === null ? ['row' => null] : (array) $offering));
        $this->assertNotNull($offering);
        $this->assertSame(45000, (int) ((array) $offering)['price_minor']);

        // A price nobody has set yet is stored as no number, and read back as no number:
        // zero means free, and the two must never be the same row.
        $xray = (string) $this->postJson("/api/v1/providers/{$provider}/services", [
            'service_code' => 'XRAY', 'name_ar' => 'أشعة', 'name_en' => 'X-ray', 'booking_letter' => 'X', 'default_duration_minutes' => 15,
        ])->assertCreated()->json('service_id');

        $later = $this->postJson("/api/v1/providers/{$provider}/offerings", [
            'doctor_profile_id' => $doctorProfile,
            'provider_service_id' => $xray,
            'branch_id' => null,
            'booking_mode' => 'instant',
            'duration_minutes' => 15,
            'price_minor' => null,
            'price_undetermined' => true,
        ])->assertCreated();

        $undeterminedId = (string) $later->json('offering_id');
        $row = DB::table('doctor_service_branches')->where('id', $undeterminedId)->first(['price_minor']);

        fwrite(STDOUT, "\n  [db] undetermined price             doctor_service_branches ".json_encode(['price_minor' => $row === null ? 'missing' : ((array) $row)['price_minor']]));

        $this->assertNotNull($row);
        $this->assertNull(((array) $row)['price_minor']);

        $read = $this->getJson("/api/v1/providers/{$provider}/catalogue")->assertOk()->json('offerings');
        $found = 'missing';

        foreach ((array) $read as $one) {
            if (((array) $one)['id'] === $undeterminedId) {
                $found = ((array) $one)['price_minor'];
            }
        }

        $this->assertNull($found, 'an undetermined price must not read back as a number');

        // And a price of zero stays a zero: free is a decision, not an absence.
        $this->patchJson("/api/v1/providers/{$provider}/offerings/{$undeterminedId}", [
            'price_minor' => 0,
            'price_undetermined' => false,
        ])->assertOk();

        $this->assertSame(0, (int) DB::table('doctor_service_branches')->where('id', $undeterminedId)->value('price_minor'));
    }

    public function test_a_team_member_is_rows_and_a_role_grant(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $before = DB::table('provider_memberships')->where('provider_id', $provider)->count();
        fwrite(STDOUT, "\n  [db] before: members                 provider_memberships     ".json_encode(['count' => $before]));

        $email = Str::lower(Str::random(6)).'@example.test';
        $added = $this->postJson("/api/v1/providers/{$provider}/members", [
            'email' => $email,
            'name' => 'منى عبد الله',
            'password' => 'TempPassword123!',
            'role' => 'booking_employee',
            'preset' => 'reception',
            'capabilities' => ['booking', 'operations'],
        ])->assertCreated();
        $membership = (string) $added->json('membership_id');
        $memberUser = (string) DB::table('provider_memberships')->where('id', $membership)->value('user_id');

        $this->assertSame($before + 1, DB::table('provider_memberships')->where('provider_id', $provider)->count());
        $this->show('after: member', 'provider_memberships', ['id' => $membership], ['status', 'user_id']);
        $this->show('after: member account', 'users', ['id' => $memberUser], ['name', 'email']);

        $roles = DB::table('provider_role_assignments')->where('membership_id', $membership)->pluck('role')->all();
        fwrite(STDOUT, "\n  [db] after: member roles            provider_role_assignments ".json_encode($roles, JSON_UNESCAPED_UNICODE));
        $this->assertContains('booking_employee', $roles);

        // The team screen's own read.
        $members = $this->getJson("/api/v1/providers/{$provider}/members")->assertOk();
        $this->assertStringContainsString('منى عبد الله', (string) json_encode($members->json(), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_schedule_is_rows_the_app_books_from(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        $this->makeOffering($provider, $branch, $doctor, $service);

        // Writing a doctor's week is the `staff` grant's work, so the writer holds it.
        $writer = $this->makeUser();
        $writerMembership = $this->makeMembership($provider, $writer);
        $this->makeCapabilityGrant($provider, $writerMembership, 'staff');
        $this->authenticate($writer);

        fwrite(STDOUT, "\n  [db] before: schedule rules         doctor_schedule_rules    ".json_encode(['count' => DB::table('doctor_schedule_rules')->where('provider_id', $provider)->count()]));

        $this->putJson("/api/v1/providers/{$provider}/doctors/{$doctor}/availability", [
            'branch_id' => $branch,
            'consultation_duration_minutes' => 30,
            'days' => [
                ['weekday' => 0, 'from' => '10:00', 'to' => '14:00'],
                ['weekday' => 2, 'from' => '10:00', 'to' => '14:00'],
            ],
        ])->assertOk();

        $rules = DB::table('doctor_schedule_rules')->where('provider_id', $provider)->count();
        fwrite(STDOUT, "\n  [db] after: schedule rules          doctor_schedule_rules    ".json_encode(['count' => $rules]));
        $this->assertSame(2, $rules);

        // The same rules, read back through the door the app uses.
        $this->getJson("/api/v1/providers/{$provider}/doctors/{$doctor}/availability")->assertOk()
            ->assertJsonPath('consultation_duration_minutes', 30);
    }

    public function test_the_account_name_and_photo_are_rows_the_header_reads(): void
    {
        $user = $this->makeUser();
        $this->authenticate($user);

        $this->show('before: account', 'users', ['id' => $user], ['name', 'photo_url']);
        $this->patchJson('/api/v1/auth/me', ['name' => 'محمود رمضان'])->assertOk();
        $this->assertSame('محمود رمضان', $this->show('after: account', 'users', ['id' => $user], ['name'])['name']);

        $this->postJson('/api/v1/auth/me/photo', ['photo' => $this->png('me', 40)])->assertOk();
        $photo = $this->show('after: account photo', 'user_photos', ['user_id' => $user], ['byte_size', 'mime_type', 'updated_at']);
        $this->assertGreaterThan(0, (int) $photo['byte_size']);

        // What `auth/me` answers is what the header draws, on a request that resolves
        // the account after the picture was written.
        $this->app['auth']->forgetGuards();
        $me = $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertSame('محمود رمضان', $me->json('user.name'));
        $this->assertNotNull($me->json('user.photo_url'));
        $this->get('/api/v1/auth/me/photo')->assertOk();

        $this->deleteJson('/api/v1/auth/me/photo')->assertOk();
        $this->assertSame(0, DB::table('user_photos')->where('user_id', $user)->count());
    }

    public function test_the_password_change_is_a_hash_that_signs_in(): void
    {
        $user = $this->makeUser();
        DB::table('users')->where('id', $user)->update(['password' => bcrypt('OldPassword123!')]);
        $this->authenticate($user);

        $before = (string) DB::table('users')->where('id', $user)->value('password');
        $this->postJson('/api/v1/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertOk();

        $after = (string) DB::table('users')->where('id', $user)->value('password');
        fwrite(STDOUT, "\n  [db] after: password hash           users                    ".json_encode(['changed' => $before !== $after, 'algo' => substr($after, 0, 4)]));
        $this->assertNotSame($before, $after);
        $this->assertTrue(password_verify('NewPassword123!', $after));

        // The new password is the one that opens the door.
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', [
            'email' => (string) DB::table('users')->where('id', $user)->value('email'),
            'password' => 'NewPassword123!',
        ])->assertOk();
    }

    public function test_the_confirmed_number_is_written_on_the_account(): void
    {
        $user = $this->makeUnverifiedUser();
        $this->authenticate($user);

        $this->show('before: number', 'users', ['id' => $user], ['phone', 'phone_verified_at']);
        $sent = $this->postJson('/api/v1/auth/me/phone/code', ['phone' => self::PATIENT])->assertOk()->assertJsonPath('sent', true);

        $this->postJson('/api/v1/auth/me/phone/verify', [
            'phone' => self::PATIENT,
            'code' => (string) $sent->json('demo_code'),
        ])->assertOk()->assertJsonPath('verified', true);

        $after = $this->show('after: number', 'users', ['id' => $user], ['phone', 'phone_verified_at']);
        $this->assertSame(self::PATIENT, $after['phone']);
        $this->assertNotNull($after['phone_verified_at']);

        // The guard still holds the account it resolved before the write; a fresh
        // request is what the screen makes.
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me/phone')->assertOk()->assertJsonPath('phone', self::PATIENT);
    }

    public function test_a_visit_can_exist_before_its_price_does(): void
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $this->makeAffiliation($provider, $doctor);
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, null, '2027-03-01 09:00:00');

        // The visit is real and its price is not: the obligation carries no amount.
        $obligation = ObligationService::createForAppointment(
            $provider,
            $appointment,
            null,
            'EGP',
            'pay_at_clinic',
            'cash',
            $this->supervisorFor($provider),
        );

        $row = DB::table('payment_obligations')->where('id', $obligation)->first(['amount_minor', 'price_minor', 'state']);

        fwrite(STDOUT, "\n  [db] obligation without amount      payment_obligations      ".json_encode($row === null ? ['row' => null] : (array) $row));

        $this->assertNotNull($row);
        $this->assertNull(((array) $row)['amount_minor']);
        $this->assertNull(((array) $row)['price_minor']);
        $this->assertSame('unpaid', (string) ((array) $row)['state']);

        // Nothing can be collected against a price nobody has set.
        $this->authenticate($this->supervisorFor($provider));

        $refused = $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/providers/{$provider}/obligations/{$obligation}/payments", [
                'amount_minor' => 10000,
                'method' => 'cash',
            ]);

        fwrite(STDOUT, "\n  [db] paying it early                payment_obligations      ".json_encode([
            'status' => $refused->status(),
            'reason' => $refused->json('reason'),
            'body' => $refused->json(),
            'amount_minor' => DB::table('payment_obligations')->where('id', $obligation)->value('amount_minor'),
        ]));

        $this->assertNotSame(200, $refused->status());
        $this->assertNull(DB::table('payment_obligations')->where('id', $obligation)->value('amount_minor'));

        // The desk sets the price when the patient arrives, and from that moment the
        // visit is collectable. It is written once: a second attempt does not rewrite it.
        $this->patchJson("/api/v1/providers/{$provider}/obligations/{$obligation}/amount", [
            'amount_minor' => 87500,
        ])->assertSuccessful();

        $set = DB::table('payment_obligations')->where('id', $obligation)->first(['amount_minor', 'price_minor', 'state']);

        fwrite(STDOUT, "\n  [db] amount set at the desk         payment_obligations      ".json_encode($set === null ? ['row' => null] : (array) $set));

        $this->assertSame(87500, (int) ((array) $set)['amount_minor']);
        $this->assertSame(87500, (int) ((array) $set)['price_minor']);

        $this->patchJson("/api/v1/providers/{$provider}/obligations/{$obligation}/amount", ['amount_minor' => 100])->assertStatus(409);
        $this->assertSame(87500, (int) DB::table('payment_obligations')->where('id', $obligation)->value('amount_minor'));

        // Now the money can be taken, and it lands against that amount.
        $this->withHeaders(['Idempotency-Key' => (string) Str::uuid()])
            ->postJson("/api/v1/providers/{$provider}/obligations/{$obligation}/payments", [
                'amount_minor' => 87500,
                'method' => 'cash',
            ])->assertSuccessful();

        fwrite(STDOUT, "\n  [db] paid after setting             payment_obligations      ".json_encode([
            'state' => DB::table('payment_obligations')->where('id', $obligation)->value('state'),
            'paid_minor' => DB::table('payment_transactions')->where('obligation_id', $obligation)->where('type', 'payment')->sum('amount_minor'),
        ]));

        $this->assertSame('paid', (string) DB::table('payment_obligations')->where('id', $obligation)->value('state'));
    }

    private function makeUnverifiedUser(): string
    {
        $userId = $this->makeUser();

        DB::table('users')->where('id', $userId)->update(['phone' => null, 'phone_verified_at' => null]);

        return $userId;
    }

    private function supervisorFor(string $providerId): string
    {
        $userId = $this->makeUser();
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $userId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('persistence-audit')->plainTextToken);
    }
}
