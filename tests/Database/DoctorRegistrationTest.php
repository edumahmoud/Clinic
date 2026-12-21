<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\DoctorRegistration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Registration is the verification step: the profile is active immediately, and
 * the licence number is required, numeric and unique.
 */
final class DoctorRegistrationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_registration_activates_the_doctor_immediately(): void
    {
        $userId = $this->makeUser();

        $result = (new DoctorRegistration)->register($userId, '1234567', 'Egyptian Medical Syndicate');

        $this->assertSame('verified', $result['verification_status']);

        $row = (array) DB::table('doctor_profiles')->where('id', $result['id'])->first();
        $this->assertSame('1234567', $row['license_number'] ?? null);
        $this->assertSame('verified', $row['verification_status'] ?? null);
        $this->assertNotNull($row['verified_at'] ?? null);
    }

    public function test_a_non_numeric_licence_number_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new DoctorRegistration)->register($this->makeUser(), 'EG-12345');
    }

    public function test_the_same_licence_number_cannot_be_registered_twice(): void
    {
        (new DoctorRegistration)->register($this->makeUser(), '7654321');

        $this->expectException(QueryException::class);

        (new DoctorRegistration)->register($this->makeUser(), '7654321');
    }

    /**
     * The number people read in an address is allocated from the table itself.
     *
     * Two registrations that read the same "next number" is exactly what happens when
     * two managers hire at the same moment: the unique index refuses one of them. It is
     * read again and the doctor still lands - a hire must not fail because somebody else
     * was hired at the same instant.
     */
    public function test_a_number_taken_between_the_read_and_the_write_is_read_again(): void
    {
        $first = (new DoctorRegistration)->register($this->makeUser(), '500001');
        $taken = (int) DB::table('doctor_profiles')->where('id', $first['id'])->value('reference');

        // The row that got there first: it holds the number this registration is about
        // to compute, which is the collision the race produces.
        DB::table('doctor_profiles')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $this->makeUser(),
            'reference' => $taken + 1,
            'license_number' => '500002',
            'verification_status' => 'verified',
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $second = (new DoctorRegistration)->register($this->makeUser(), '500003');

        $landed = (int) DB::table('doctor_profiles')->where('id', $second['id'])->value('reference');

        $this->assertSame($taken + 2, $landed);
        $this->assertSame(3, DB::table('doctor_profiles')->count());
    }

    public function test_every_doctor_lands_with_a_number_of_their_own(): void
    {
        $numbers = [];

        for ($index = 0; $index < 12; $index++) {
            $profile = (new DoctorRegistration)->register($this->makeUser(), (string) (600000 + $index));
            $numbers[] = (int) DB::table('doctor_profiles')->where('id', $profile['id'])->value('reference');
        }

        $this->assertCount(12, array_unique($numbers));
        $this->assertSame(range(1, 12), $numbers);
    }

    public function test_one_user_cannot_hold_two_doctor_profiles(): void
    {
        $userId = $this->makeUser();
        (new DoctorRegistration)->register($userId, '111222');

        $this->expectException(QueryException::class);

        (new DoctorRegistration)->register($userId, '333444');
    }
}
