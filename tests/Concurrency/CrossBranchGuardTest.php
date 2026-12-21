<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Booking\AppointmentHistory;
use App\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Tests\Support\ConcurrencyFixtures;
use Tests\TestCase;

/**
 * The guard row is a UTC date, so two branches in two timezones still queue.
 *
 * A doctor who works at a Cairo branch and a Dubai branch sees the same evening fall
 * on two different local days. With local-day guard keys the two writers take
 * different rows, both pass the overlap check, and the same slot is sold twice. The
 * key is the UTC date of each end of the appointment instead, which every
 * overlapping pair shares.
 */
final class CrossBranchGuardTest extends TestCase
{
    use ConcurrencyFixtures;
    use RefreshDatabase;

    public function test_an_overlapping_booking_in_another_timezone_takes_the_same_guard_row(): void
    {
        $pdo = $this->secondConnection();
        $seeded = $this->seedCommitted($pdo);

        [$dubaiBranch, $dubaiOffering, $dubaiSlot] = $this->addDubaiBranch($pdo, $seeded);
        $cairoSlot = $this->addSlot($pdo, $seeded, $seeded['branch'], $seeded['offering'], '2027-05-04 21:00:00', '2027-05-04 21:30:00');

        // The Dubai slot is 00:45 on 5 May locally and the Cairo slot is 23:00 on
        // 4 May locally; both start on 4 May in UTC and overlap each other.
        $pdo->beginTransaction();
        $pdo->exec(sprintf(
            "insert into doctor_schedule_guards (doctor_profile_id, service_date, created_at) values (%s, '2027-05-04', now(6))",
            $pdo->quote($seeded['doctor'])
        ));
        $pdo->query(sprintf(
            'select doctor_profile_id from doctor_schedule_guards where doctor_profile_id = %s and service_date = %s for update',
            $pdo->quote($seeded['doctor']),
            $pdo->quote('2027-05-04')
        ))->fetchAll();

        DB::statement('set session innodb_lock_wait_timeout = 1');

        $blocked = (app(BookingService::class))->book(
            $seeded['provider'], $dubaiSlot, $seeded['patient'], $seeded['actor'], 'key-dubai', 'web', AppointmentHistory::PROVIDER);

        // It waited on the row the other session holds, so the key is timezone-free.
        $this->assertFalse($blocked->isSuccess());
        $this->assertSame('lock_wait_timeout', $blocked->reason);
        $this->assertSame(0, DB::table('appointments')->count());

        $pdo->rollBack();

        // With the row free the same booking goes through, and the second, overlapping
        // booking is refused by the occupancy check even though its local day differs.
        $dubai = (app(BookingService::class))->book(
            $seeded['provider'], $dubaiSlot, $seeded['patient'], $seeded['actor'], 'key-dubai', 'web', AppointmentHistory::PROVIDER);
        $this->assertTrue($dubai->isSuccess(), 'dubai booking refused: '.$dubai->reason);

        $overlapping = (app(BookingService::class))->book(
            $seeded['provider'], $cairoSlot, $seeded['patient'], $seeded['actor'], 'key-cairo', 'web', AppointmentHistory::PROVIDER);

        $this->assertFalse($overlapping->isSuccess());
        $this->assertSame('slot_unavailable', $overlapping->status);
        $this->assertSame('doctor_busy', $overlapping->reason);
        $this->assertSame(1, DB::table('appointments')->count());
        $this->assertSame($dubaiBranch, DB::table('appointments')->value('branch_id'));
        $this->assertSame($dubaiOffering, DB::table('appointments')->value('offering_id'));
    }

    public function test_a_booking_holds_both_utc_dates_its_interval_touches(): void
    {
        $pdo = $this->secondConnection();
        $seeded = $this->seedCommitted($pdo);

        // 23:30 UTC on 4 May to 00:30 UTC on 5 May: one local evening in Cairo.
        $slot = $this->addSlot($pdo, $seeded, $seeded['branch'], $seeded['offering'], '2027-05-04 23:30:00', '2027-05-05 00:30:00');

        $result = (app(BookingService::class))->book(
            $seeded['provider'], $slot, $seeded['patient'], $seeded['actor'], 'key-midnight', 'web', AppointmentHistory::PROVIDER);

        $this->assertTrue($result->isSuccess(), 'booking refused: '.$result->reason);

        $dates = DB::table('doctor_schedule_guards')
            ->where('doctor_profile_id', $seeded['doctor'])
            ->pluck('service_date')
            ->map(static fn (mixed $date): string => (string) $date)
            ->all();

        sort($dates);

        $this->assertSame(['2027-05-04', '2027-05-05'], $dates);
    }

    /**
     * @param  array<string, string>  $seeded
     * @return array{0: string, 1: string, 2: string}
     */
    private function addDubaiBranch(PDO $pdo, array $seeded): array
    {
        $branch = (string) Str::uuid();
        $offering = (string) Str::uuid();

        $pdo->exec(sprintf(
            "insert into branches (id, provider_id, code, name, country_code, timezone, status)
             values (%s, %s, 'DXB', 'Dubai Branch', 'AE', 'Asia/Dubai', 'active')",
            $pdo->quote($branch),
            $pdo->quote($seeded['provider'])
        ));

        $pdo->exec(sprintf(
            "insert into doctor_service_branches (id, provider_id, branch_id, doctor_profile_id, provider_service_id,
                booking_mode, duration_minutes, price_minor, currency, collection_policy, status)
             select %s, provider_id, %s, doctor_profile_id, provider_service_id,
                'instant', duration_minutes, price_minor, currency, collection_policy, 'active'
               from doctor_service_branches where id = %s",
            $pdo->quote($offering),
            $pdo->quote($branch),
            $pdo->quote($seeded['offering'])
        ));

        $slot = $this->addSlot($pdo, $seeded, $branch, $offering, '2027-05-04 20:45:00', '2027-05-04 21:15:00');

        return [$branch, $offering, $slot];
    }

    /**
     * @param  array<string, string>  $seeded
     */
    private function addSlot(PDO $pdo, array $seeded, string $branch, string $offering, string $startsAt, string $endsAt): string
    {
        $slot = (string) Str::uuid();

        $pdo->exec(sprintf(
            "insert into appointment_slots (id, provider_id, branch_id, offering_id, schedule_version, starts_at, ends_at, capacity, status)
             values (%s, %s, %s, %s, 1, %s, %s, 1, 'open')",
            $pdo->quote($slot),
            $pdo->quote($seeded['provider']),
            $pdo->quote($branch),
            $pdo->quote($offering),
            $pdo->quote($startsAt),
            $pdo->quote($endsAt)
        ));

        return $slot;
    }
}
