<?php

declare(strict_types=1);

namespace Tests\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Real rows, inserted through the database, for integrity tests. Nothing here
 * fakes a query or a constraint: the tests exercise the MySQL schema itself.
 */
trait TenantFixtures
{
    protected function makeUser(): string
    {
        $id = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $id,
            'name' => 'Fixture User',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'account_status' => 'active',
            // A fixture account is a verified one: registration sets this column when
            // the number's WhatsApp code comes back, and the booking and profile doors
            // read it. A test that needs an unverified account clears it.
            'phone_verified_at' => now(),
        ]);

        return $id;
    }

    /**
     * A registered patient account holding this number, as registering leaves one.
     *
     * The sign-in door signs an account in and never opens one, so a test that walks
     * that door starts from an account that already exists.
     */
    protected function makeRegisteredPatient(string $phone, bool $verified = true): string
    {
        $id = (string) Str::uuid();

        DB::table('users')->insert([
            'id' => $id,
            'name' => 'مريض مسجل',
            'phone' => $phone,
            'phone_verified_at' => $verified ? now() : null,
            'account_status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    protected function makeProvider(): string
    {
        $id = (string) Str::uuid();

        DB::table('providers')->insert([
            'id' => $id,
            'provider_type' => 'clinic',
            'legal_name' => 'Fixture Clinic LLC',
            'display_name' => 'Fixture Clinic',
            'country_code' => 'EG',
            'default_currency' => 'EGP',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeBranch(string $providerId, string $code = 'MAIN'): string
    {
        $id = (string) Str::uuid();

        DB::table('branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'code' => $code,
            'name' => 'Fixture Branch',
            'country_code' => 'EG',
            'timezone' => 'Africa/Cairo',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeMembership(string $providerId, string $userId): string
    {
        $id = (string) Str::uuid();

        DB::table('provider_memberships')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'user_id' => $userId,
            'status' => 'active',
        ]);

        return $id;
    }

    /**
     * A capability the provider actually granted, with the window a real grant has.
     */
    protected function makeCapabilityGrant(string $providerId, string $membershipId, string $capability): void
    {
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'capability' => $capability,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function makeDoctorProfile(?string $userId = null): string
    {
        $userId ??= $this->makeUser();
        $id = (string) Str::uuid();

        DB::table('doctor_profiles')->insert([
            'id' => $id,
            'user_id' => $userId,
            'license_number' => (string) random_int(1000000, 9999999),
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        return $id;
    }

    protected function makeService(string $providerId, string $code = 'CONSULT'): string
    {
        $id = (string) Str::uuid();

        DB::table('provider_services')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'service_code' => $code,
            // Every service carries the letter its references start with, because the
            // schema refuses a second one and a test that made two services needs two
            // letters. The first free capital is what the console would have offered.
            'booking_letter' => $this->freeLetter($providerId, $code),
            'name_ar' => 'استشارة',
            'name_en' => 'Consultation',
            'default_duration_minutes' => 30,
            'status' => 'active',
        ]);

        return $id;
    }

    /** The letter the centre has not given away yet: the code's first, then A-Z. */
    private function freeLetter(string $providerId, string $code): string
    {
        $taken = DB::table('provider_services')
            ->where('provider_id', $providerId)
            ->whereNotNull('booking_letter')
            ->pluck('booking_letter')
            ->map(static fn ($letter): string => strtoupper((string) $letter))
            ->all();

        $preferred = strtoupper(substr($code, 0, 1));

        foreach (array_merge([$preferred], str_split('ABCDEFGHIJKLMNOPQRSTUVWXYZ')) as $letter) {
            if ($letter !== '' && ! in_array($letter, $taken, true)) {
                return $letter;
            }
        }

        throw new \RuntimeException('no letter left for this centre');
    }

    /**
     * A reference for a row written straight into the table.
     *
     * Minting needs the service's row and its transaction, and these fixtures write
     * appointments that were never booked: the reference is a label here, not a number
     * the service issued.
     */
    protected function aReference(): string
    {
        return 'T-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT);
    }

    protected function makeOffering(string $providerId, string $branchId, string $doctorId, string $serviceId): string
    {
        $id = (string) Str::uuid();

        // A provider may only sell for a doctor who works there, so the fixture records
        // the affiliation the staff flow would have recorded.
        $this->makeAffiliation($providerId, $doctorId, $branchId);

        DB::table('doctor_service_branches')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'doctor_profile_id' => $doctorId,
            'provider_service_id' => $serviceId,
            'booking_mode' => 'instant',
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'collection_policy' => 'pay_at_clinic',
            'status' => 'active',
        ]);

        return $id;
    }

    protected function makeAffiliation(string $providerId, string $doctorId, ?string $branchId = null): string
    {
        $existing = DB::table('doctor_affiliations')
            ->where('provider_id', $providerId)
            ->where('doctor_profile_id', $doctorId)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('doctor_affiliations')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'doctor_profile_id' => $doctorId,
            'branch_id' => $branchId,
            'status' => 'active',
            'verification_status' => 'verified',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    protected function makeSchedule(string $providerId, string $offeringId, int $version = 1): string
    {
        // Idempotent: a test may ask for the same week twice, and the schema has one row
        // per (provider, offering, version).
        $existing = DB::table('doctor_schedules')
            ->where('provider_id', $providerId)
            ->where('offering_id', $offeringId)
            ->where('schedule_version', $version)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('doctor_schedules')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'offering_id' => $offeringId,
            'schedule_version' => $version,
            'timezone' => 'Africa/Cairo',
            'status' => 'published',
        ]);

        return $id;
    }

    protected function makeSlot(string $providerId, string $branchId, string $offeringId, int $version, string $startsAt): string
    {
        // Idempotent: one slot per offering and start is the schema's own rule, and
        // publishing now writes the week for every service, so a test that places a
        // slot by hand may find the publisher already put one there.
        $existing = DB::table('appointment_slots')
            ->where('offering_id', $offeringId)
            ->where('starts_at', $startsAt)
            ->value('id');

        if (is_string($existing)) {
            return $existing;
        }

        $id = (string) Str::uuid();

        DB::table('appointment_slots')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'offering_id' => $offeringId,
            'schedule_version' => $version,
            'starts_at' => $startsAt,
            'ends_at' => date('Y-m-d H:i:s', strtotime($startsAt) + 1800),
            'capacity' => 1,
            'status' => 'open',
        ]);

        return $id;
    }

    protected function makePatient(?string $userId = null): string
    {
        $id = (string) Str::uuid();

        DB::table('patients')->insert([
            'id' => $id,
            'user_id' => $userId,
            'display_name' => 'Fixture Patient',
            'locale' => 'ar',
            'status' => 'active',
        ]);

        return $id;
    }

    /**
     * A visit that has already started.
     *
     * A note or a prescription is only written on a visit that has happened, so a test
     * that writes one needs a visit in the past - and one recent enough to still be the
     * visit the clinic is working on. This is that time: a few minutes ago, the same way
     * a fixed date like `2026-12-01` worked before the rule existed, without going stale.
     */
    protected function justHappened(int $minutesAgo = 10): string
    {
        return CarbonImmutable::now('UTC')->subMinutes($minutesAgo)->format('Y-m-d H:i:s');
    }

    protected function makeAppointment(
        string $providerId,
        string $branchId,
        string $offeringId,
        string $doctorId,
        string $patientId,
        ?string $slotId,
        string $startsAt = '2027-02-01 09:00:00',
        ?string $endsAt = null
    ): string {
        // The schema refuses a visit that ends before it starts, and a fixture that
        // passes only a start used to keep the default end in February: the row never
        // inserted, so the test never reached its assertion. The end follows the start.
        $endsAt ??= CarbonImmutable::parse($startsAt, 'UTC')->addMinutes(30)->format('Y-m-d H:i:s');

        $id = (string) Str::uuid();

        DB::table('appointments')->insert([
            'id' => $id,
            'booking_reference' => $this->aReference(),
            'provider_id' => $providerId,
            'branch_id' => $branchId,
            'patient_id' => $patientId,
            'doctor_profile_id' => $doctorId,
            'offering_id' => $offeringId,
            'slot_id' => $slotId,
            'booking_mode' => 'instant',
            'booking_channel' => 'web',
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'duration_minutes' => 30,
            'price_minor' => 25000,
            'currency' => 'EGP',
            'status' => 'confirmed',
        ]);

        return $id;
    }

    protected function makeReservation(
        string $providerId,
        string $appointmentId,
        string $slotId,
        string $patientId,
        string $state = 'active_hold'
    ): string {
        $id = (string) Str::uuid();

        DB::table('appointment_reservations')->insert([
            'id' => $id,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'slot_id' => $slotId,
            'patient_id' => $patientId,
            'state' => $state,
            'expires_at' => in_array($state, ['active_hold', 'active_approval_request'], true)
                ? now()->addMinutes(10)
                : null,
        ]);

        return $id;
    }

    protected function makeOccupancy(
        string $providerId,
        string $doctorId,
        string $appointmentId,
        string $start = '2027-02-01 09:00:00',
        string $end = '2027-02-01 09:30:00'
    ): string {
        $id = (string) Str::uuid();

        DB::table('doctor_occupancy_blocks')->insert([
            'id' => $id,
            'doctor_profile_id' => $doctorId,
            'provider_id' => $providerId,
            'appointment_id' => $appointmentId,
            'occupied_start' => $start,
            'occupied_end' => $end,
            'status' => 'active',
        ]);

        return $id;
    }
}
