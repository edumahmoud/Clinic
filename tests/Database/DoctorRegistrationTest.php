<?php

declare(strict_types=1);

namespace Tests\Database;

use App\Services\DoctorRegistration;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

final class DoctorRegistrationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_new_doctor_profile_starts_pending_and_can_be_activated(): void
    {
        $userId = $this->makeUser();

        $result = (new DoctorRegistration)->register($userId, 'EG-12345', 'Egyptian Medical Syndicate');

        $this->assertSame('pending', $result['verification_status']);
        $this->assertTrue((new DoctorRegistration)->activate($result['id']));

        $row = (array) DB::table('doctor_profiles')->where('id', $result['id'])->first();
        $this->assertSame('verified', $row['verification_status'] ?? null);
        $this->assertNotNull($row['verified_at'] ?? null);
    }

    public function test_activation_is_idempotent_and_leaves_a_verified_profile_alone(): void
    {
        $userId = $this->makeUser();
        $result = (new DoctorRegistration)->register($userId, 'EG-999', 'Authority');

        $this->assertTrue((new DoctorRegistration)->activate($result['id']));
        $this->assertFalse((new DoctorRegistration)->activate($result['id']));
    }

    public function test_registration_alone_verifies_when_approval_is_switched_off(): void
    {
        config(['identity.doctor_approval_required' => false]);

        $userId = $this->makeUser();
        $result = (new DoctorRegistration)->register($userId, 'EG-777', 'Authority');

        $this->assertSame('verified', $result['verification_status']);
    }

    public function test_one_user_cannot_hold_two_doctor_profiles(): void
    {
        $userId = $this->makeUser();
        (new DoctorRegistration)->register($userId, 'EG-1', 'Authority');

        $this->expectException(QueryException::class);

        (new DoctorRegistration)->register($userId, 'EG-2', 'Authority');
    }
}
