<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * A clinic manager hires: the account is created with the membership, in one step.
 *
 * Before this, adding a member meant adding an account that already existed. A manager
 * hiring a receptionist usually has no account to point at, so the address carries a
 * name and a temporary password and both rows are written together - inside the same
 * checks the authorization matrix makes non-negotiable: what the caller may grant is
 * decided first, nobody grants themselves anything, and a refused membership leaves no
 * account behind.
 */
final class StaffAccountCreationTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const TEMPORARY = 'Temporary!Passw0rd';

    public function test_a_supervisor_creates_the_account_and_the_membership_in_one_step(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $response = $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Dr. Hana Adel',
            'email' => 'Hana.Adel@Clinic.Test',
            'password' => self::TEMPORARY,
            'role' => 'doctor',
        ]);

        $response->assertCreated()->assertJsonPath('roles', ['doctor']);

        $user = User::query()->where('email', 'hana.adel@clinic.test')->firstOrFail();

        $this->assertSame('Dr. Hana Adel', $user->name);
        $this->assertSame('active', $user->account_status);
        $this->assertNotSame(self::TEMPORARY, $user->password);
        $this->assertTrue(Hash::check(self::TEMPORARY, (string) $user->password));

        // The manager typed this password, so it is temporary and the account knows it.
        $this->assertTrue((bool) $user->password_change_required);

        // A clinic role, never platform authority.
        $this->assertSame(0, DB::table('platform_role_assignments')->where('user_id', (string) $user->id)->count());
        $this->assertSame(
            1,
            DB::table('provider_memberships')->where('provider_id', $provider)->where('user_id', (string) $user->id)->count()
        );
    }

    public function test_the_new_member_can_sign_in_and_is_held_to_the_password_screen(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Reception One',
            'email' => 'reception.one@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'booking_employee',
        ])->assertCreated();

        $this->app['auth']->forgetGuards();

        $token = (string) $this->postJson('/api/v1/auth/token', [
            'email' => 'reception.one@clinic.test',
            'password' => self::TEMPORARY,
        ])->assertOk()->json('token');

        $this->withToken($token)
            ->getJson('/api/v1/providers/'.$provider.'/members')
            ->assertForbidden()
            ->assertJsonPath('reason', 'password_change_required');

        $this->withToken($token)
            ->postJson('/api/v1/auth/password', [
                'current_password' => self::TEMPORARY,
                'password' => 'Reception!Own2026',
            ])
            ->assertOk();

        // The account is released: it is a member, and it can read its own membership
        // now that the password is its own.
        $this->withToken($token)
            ->getJson('/api/v1/me/memberships')
            ->assertOk();

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.password_change_required', false);
    }

    public function test_an_address_that_already_has_an_account_is_refused_not_attached(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $existing = $this->makeUser();
        $email = (string) DB::table('users')->where('id', $existing)->value('email');

        DB::table('users')->where('id', $existing)->update(['password' => Hash::make('TheirOwn!Passw0rd')]);

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'email' => $email,
            'name' => 'A Name That Is Ignored',
            'password' => self::TEMPORARY,
            'role' => 'booking_employee',
        ])->assertStatus(409)->assertJsonPath('reason', 'email_taken');

        $user = User::query()->findOrFail($existing);

        $this->assertSame('Fixture User', $user->name);
        $this->assertTrue(Hash::check('TheirOwn!Passw0rd', (string) $user->password));
        $this->assertSame(0, DB::table('provider_memberships')
            ->where('provider_id', $provider)
            ->where('user_id', $existing)
            ->count());
    }

    public function test_a_delegate_cannot_create_a_supervisor_and_leaves_no_account_behind(): void
    {
        $provider = $this->makeProvider();
        $this->supervisorFor($provider);

        $delegate = $this->makeUser();
        $membershipId = $this->membershipWithRole($provider, $delegate, 'booking_employee');
        $this->makeCapabilityGrant($provider, $membershipId, 'staff');

        $this->authenticate($delegate);

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'A Manager',
            'email' => 'sneaky.manager@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'provider_supervisor',
        ])->assertForbidden()->assertJsonPath('reason', 'supervisor_required');

        $this->assertSame(0, DB::table('users')->where('email', 'sneaky.manager@clinic.test')->count());
        // The supervisor and the delegate; the refused hire added no third.
        $this->assertSame(2, DB::table('provider_memberships')->where('provider_id', $provider)->count());
    }

    public function test_the_caller_cannot_grant_themselves_an_account(): void
    {
        $provider = $this->makeProvider();
        $supervisor = $this->supervisorFor($provider);
        $this->authenticate($supervisor);

        $email = (string) DB::table('users')->where('id', $supervisor)->value('email');

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'email' => $email,
            'name' => 'Me',
            'password' => self::TEMPORARY,
            'role' => 'provider_supervisor',
        ])->assertForbidden()->assertJsonPath('reason', 'self_change');

        $this->assertSame('Fixture User', (string) DB::table('users')->where('id', $supervisor)->value('name'));
    }

    public function test_an_address_with_no_account_and_no_password_is_still_refused(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'email' => 'nobody@clinic.test',
            'role' => 'booking_employee',
        ])->assertNotFound()->assertJsonPath('reason', 'user_not_found');

        $this->assertSame(0, DB::table('users')->where('email', 'nobody@clinic.test')->count());
    }

    public function test_a_short_temporary_password_is_refused_before_anything_is_written(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Too Short',
            'email' => 'short.password@clinic.test',
            'password' => 'short',
            'role' => 'booking_employee',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

        $this->assertSame(0, DB::table('users')->where('email', 'short.password@clinic.test')->count());
    }

    public function test_a_new_member_is_never_a_platform_administrator(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->postJson('/api/v1/providers/'.$provider.'/members', [
            'name' => 'Clinic Manager Two',
            'email' => 'manager.two@clinic.test',
            'password' => self::TEMPORARY,
            'role' => 'provider_supervisor',
        ])->assertCreated();

        $this->assertSame(0, DB::table('platform_role_assignments')->count());
    }

    private function supervisorFor(string $providerId): string
    {
        return $this->membershipWithRole($providerId, $this->makeUser(), 'provider_supervisor', true);
    }

    private function membershipWithRole(string $providerId, string $userId, string $role, bool $returnUser = false): string
    {
        $membershipId = $this->makeMembership($providerId, $userId);

        DB::table('provider_memberships')->where('id', $membershipId)->update([
            'post' => match ($role) {
                'provider_supervisor' => 'supervisor',
                'doctor' => 'doctor',
                'accountant' => 'accountant',
                default => 'reception',
            },
        ]);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $providerId,
            'membership_id' => $membershipId,
            'role' => $role,
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $returnUser ? $userId : $membershipId;
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        // The request guard caches the user it resolved, so switching accounts
        // inside one test needs the guards forgotten first.
        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('staff-account-creation-test')->plainTextToken);
    }
}
