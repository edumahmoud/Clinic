<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A doctor works in one place at a time.
 *
 * Saving his week in a branch is refused when the same hours are already his in another
 * branch, because a patient would otherwise book a time he is standing somewhere else.
 * The branches may keep different clocks, so the comparison is made on absolute time, and
 * a day written twice inside one week is refused for the same reason.
 */
final class ScheduleOverlapTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private string $provider;

    private string $doctor;

    public function test_the_same_hours_in_another_branch_are_refused(): void
    {
        $context = $this->context();

        $this->publish($context['first'], '09:00', '17:00')->assertCreated();

        $refused = $this->publish($context['second'], '09:00', '17:00');

        $refused->assertStatus(422);
        $refused->assertJsonPath('reason', 'week_overlaps_branch');
        $refused->assertJsonPath('branch_id', $context['second']);
        $refused->assertJsonPath('branch_name', 'Second Branch');
        $refused->assertJsonPath('starts_at', '09:00');
        $refused->assertJsonPath('other_starts_at', '09:00');

        // Nothing was written: a refused week leaves no half a week behind.
        $this->assertSame(1, DB::table('doctor_schedules')->count());
    }

    public function test_hours_that_do_not_clash_are_allowed(): void
    {
        $context = $this->context();

        $this->publish($context['first'], '09:00', '17:00')->assertCreated();
        $this->publish($context['second'], '18:00', '22:00')->assertCreated();

        $this->assertSame(2, DB::table('doctor_schedules')->count());
    }

    public function test_two_branches_in_different_zones_are_compared_on_absolute_time(): void
    {
        $context = $this->context();

        // Dubai is two hours ahead of Cairo: 12:00 there is 10:00 here, so the window
        // overlaps the Cairo morning even though the clock readings differ.
        DB::table('branches')->where('id', $context['second'])->update(['timezone' => 'Asia/Dubai']);

        $this->publish($context['first'], '09:00', '17:00')->assertCreated();

        $this->publish($context['second'], '12:00', '19:00')
            ->assertStatus(422)
            ->assertJsonPath('reason', 'week_overlaps_branch');

        // The same branch, later in its own evening: 20:00 in Dubai is 18:00 in Cairo,
        // after the Cairo week has ended.
        $this->publish($context['second'], '20:00', '23:00')->assertCreated();
    }

    public function test_the_same_day_written_twice_in_one_week_is_refused(): void
    {
        $context = $this->context();

        $rules = [
            ['weekday' => 1, 'local_start' => '09:00', 'local_end' => '13:00'],
            ['weekday' => 1, 'local_start' => '12:00', 'local_end' => '17:00'],
        ];

        $this->postJson($this->path($context['first']), ['rules' => $rules])
            ->assertStatus(422)
            ->assertJsonPath('reason', 'week_overlaps_itself');

        $this->assertSame(0, DB::table('doctor_schedules')->count());
    }

    /**
     * @param  array{first: string, second: string}  $context
     */
    private function publish(array $context, string $start, string $end): TestResponse
    {
        $rules = [];

        for ($weekday = 0; $weekday <= 6; $weekday++) {
            $rules[] = ['weekday' => $weekday, 'local_start' => $start, 'local_end' => $end];
        }

        return $this->postJson($this->path($context['branch']), ['rules' => $rules]);
    }

    private function path(string $branch): string
    {
        return '/api/v1/providers/'.$this->provider.'/doctors/'.$this->doctor.'/branches/'.$branch.'/schedule';
    }

    /**
     * @return array{provider: string, doctor: string, first: string, second: string}
     */
    private function context(): array
    {
        $this->provider = $this->makeProvider();
        $this->doctor = $this->makeDoctorProfile();
        $service = $this->makeService($this->provider);

        $first = $this->makeBranch($this->provider, 'MAIN');
        $second = $this->makeBranch($this->provider, 'SECOND');
        DB::table('branches')->where('id', $second)->update(['name' => 'Second Branch']);

        $this->makeOffering($this->provider, $first, $this->doctor, $service);
        $this->makeOffering($this->provider, $second, $this->doctor, $service);

        $doctorUser = (string) DB::table('doctor_profiles')->where('id', $this->doctor)->value('user_id');
        $this->makeMembership($this->provider, $doctorUser);

        $supervisor = $this->makeUser();
        $membership = $this->makeMembership($this->provider, $supervisor);
        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $this->provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::query()->findOrFail($supervisor);
        $this->app['auth']->forgetGuards();
        $this->withToken((string) $user->createToken('schedule-overlap-test')->plainTextToken);

        return [
            'provider' => $this->provider,
            'doctor' => $this->doctor,
            'first' => $first,
            'second' => $second,
        ];
    }
}
