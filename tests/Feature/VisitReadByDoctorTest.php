<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * Reading one visit by its own id.
 *
 * The record screen is sent to a visit by id, and that visit is not always in a live
 * list: a cancelled one is history the lists leave out on purpose. The read follows the
 * rule the list already uses - the doctor whose visit it is reads it, the desk and the
 * supervisor read it - instead of demanding the desk's `operations` grant, which shut the
 * doctor out of their own cancelled visit and made the record open somebody else's.
 *
 * Reading is all this opens: what a person may do to the visit is still answered per
 * action in `can`, and nothing here lets one doctor end another doctor's visit.
 */
final class VisitReadByDoctorTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_doctor_reads_their_own_cancelled_visit_by_id(): void
    {
        $context = $this->context();

        // A visit the centre cancelled: it is not in any live list, and it is still the
        // doctor's own record of what happened.
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'cancelled_by_provider']);

        $this->authenticate($context['doctor_user']);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'])
            ->assertOk()
            ->assertJsonPath('data.id', $context['appointment'])
            ->assertJsonPath('data.status', 'cancelled_by_provider');
    }

    public function test_a_doctor_who_is_not_on_the_visit_still_gets_403(): void
    {
        $context = $this->context();

        // Another doctor in the same centre, with no grant on the branch: the read is not
        // a way round the list's own scope.
        $other = $this->makeDoctorUser($context['provider']);

        $this->authenticate($other);

        $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'])
            ->assertForbidden();
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);

        $doctorUser = $this->makeUser();
        $doctor = $this->makeDoctorProfile($doctorUser);
        $this->makeMembership($provider, $doctorUser);

        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-12-07 09:00:00');
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-12-07 09:00:00');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'doctor_user' => $doctorUser,
            'patient' => $patient,
            'appointment' => $appointment,
        ];
    }

    private function makeDoctorUser(string $provider): string
    {
        $user = $this->makeUser();
        $this->makeDoctorProfile($user);
        $this->makeMembership($provider, $user);

        return $user;
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('visit-read-test')->plainTextToken);
    }
}
