<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The one line a centre writes under its name.
 *
 * What is checked: it is written when the centre is first created, it comes back on the
 * centre's own record and on the public face a sign-in door reads, a supervisor can
 * correct it and clear it, a line too long for the header is refused, and a member who is
 * not a supervisor cannot write it at all.
 */
final class CentreSloganApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const LINE = 'عيادة أسنان متخصصة في تقويم الأسنان وزراعتها';

    public function test_the_slogan_is_written_when_the_centre_is_created(): void
    {
        $founder = $this->makeUser();
        $this->authenticate($founder);

        $providerId = (string) $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Smile Clinic LLC',
            'display_name' => 'Smile Clinic',
            'name_ar' => 'عيادة الابتسامة',
            'slogan' => '  '.self::LINE.'  ',
        ])->assertCreated()->json('provider.id');

        $this->assertSame(self::LINE, DB::table('providers')->where('id', $providerId)->value('slogan'));

        // The centre's own record, which every screen draws the institution from.
        $this->getJson('/api/v1/providers/'.$providerId)
            ->assertOk()
            ->assertJsonPath('provider.slogan', self::LINE);

        // And the face a sign-in door reads before anybody is signed in.
        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('slogan', self::LINE);
    }

    public function test_a_centre_without_a_slogan_answers_null_rather_than_an_empty_line(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->getJson('/api/v1/providers/'.$provider)
            ->assertOk()
            ->assertJsonPath('provider.slogan', null);

        $this->getJson('/api/v1/branding')
            ->assertOk()
            ->assertJsonPath('slogan', null);
    }

    public function test_a_supervisor_corrects_the_slogan_and_can_clear_it(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->patchJson('/api/v1/providers/'.$provider, [
            'display_name' => 'Fixture Clinic',
            'slogan' => self::LINE,
        ])->assertOk()->assertJsonPath('slogan', self::LINE);

        $this->assertSame(self::LINE, DB::table('providers')->where('id', $provider)->value('slogan'));

        // An empty string is a decision to have no line, not a request that is ignored.
        $this->patchJson('/api/v1/providers/'.$provider, [
            'display_name' => 'Fixture Clinic',
            'slogan' => '',
        ])->assertOk()->assertJsonPath('slogan', null);

        $this->assertNull(DB::table('providers')->where('id', $provider)->value('slogan'));
    }

    public function test_a_line_too_long_for_the_header_is_refused(): void
    {
        $provider = $this->makeProvider();
        $this->authenticate($this->supervisorFor($provider));

        $this->patchJson('/api/v1/providers/'.$provider, [
            'display_name' => 'Fixture Clinic',
            'slogan' => str_repeat('ط', 161),
        ])->assertStatus(422)->assertJsonValidationErrors('slogan');

        $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'Long Slogan LLC',
            'display_name' => 'Long Slogan',
            'slogan' => str_repeat('ط', 161),
        ])->assertStatus(422)->assertJsonValidationErrors('slogan');
    }

    public function test_a_member_who_is_not_a_supervisor_cannot_write_it(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'booking_employee',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->authenticate($member);

        $this->patchJson('/api/v1/providers/'.$provider, [
            'display_name' => 'Fixture Clinic',
            'slogan' => 'سطر لا يملك هذا العضو كتابته',
        ])->assertForbidden();

        $this->assertNull(DB::table('providers')->where('id', $provider)->value('slogan'));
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

        $this->withToken((string) $user->createToken('slogan-test')->plainTextToken);
    }
}
