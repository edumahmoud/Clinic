<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\DoctorRegistration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_one_user_cannot_hold_two_doctor_profiles(): void
    {
        $userId = $this->makeUser();
        (new DoctorRegistration)->register($userId, '111222');

        $this->expectException(QueryException::class);

        (new DoctorRegistration)->register($userId, '333444');
    }
}
