<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * The first account a deployment makes is its platform administrator.
 *
 * Without the grant there is no administrator anywhere: the platform screens refuse
 * every account, and the centre the founder opens comes out `pending` with nobody able
 * to approve it - a deployment that cannot book a single visit. So the grant is written
 * with the account, in the same transaction, and this is what says so.
 */
final class SetupFounderIsPlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_founder_holds_the_platform_admin_row(): void
    {
        $this->assertSame(0, DB::table('platform_role_assignments')->count());

        $this->postJson('/api/v1/setup/admin', [
            'name' => 'مؤسس المركز',
            'email' => 'founder@example.test',
            'phone' => '+201000000001',
            'password' => 'first-account-password',
        ])->assertCreated();

        $user = User::query()->where('email', 'founder@example.test')->firstOrFail();

        $row = DB::table('platform_role_assignments')
            ->where('user_id', $user->id)
            ->where('role', 'platform_admin')
            ->first(['status', 'revoked_at', 'starts_at']);

        fwrite(STDOUT, "\n  [db] founder grant                  platform_role_assignments "
            .json_encode($row === null ? ['row' => null] : (array) $row));

        $this->assertNotNull($row);
        $this->assertSame('active', (string) ((array) $row)['status']);
        $this->assertNull(((array) $row)['revoked_at']);

        // The gate every platform screen asks, answered by the row above.
        $this->assertTrue(Gate::forUser($user)->allows('platform_admin'));
    }

    public function test_the_centre_the_founder_opens_is_active_and_a_later_one_is_not(): void
    {
        $token = (string) $this->postJson('/api/v1/setup/admin', [
            'name' => 'مؤسس المركز',
            'email' => 'founder@example.test',
            'phone' => '+201000000001',
            'password' => 'first-account-password',
        ])->assertCreated()->json('token');

        $this->withToken($token);

        $first = $this->postJson('/api/v1/providers', [
            'provider_type' => 'clinic',
            'legal_name' => 'مركز إتقان لطب الأسنان',
            'display_name' => 'مركز إتقان',
            'name_ar' => 'مركز إتقان',
            'name_en' => 'Itqan',
            'country_code' => 'EG',
            'default_currency' => 'EGP',
        ])->assertCreated();

        $provider = (string) $first->json('provider.id');
        $status = (string) DB::table('providers')->where('id', $provider)->value('status');

        fwrite(STDOUT, "\n  [db] founder's centre              providers                ".json_encode(['status' => $status]));

        $this->assertSame('active', $status);
        $this->assertSame('active', (string) $first->json('provider.status'));

        // The control: an account without the grant opens a centre that waits for
        // approval, which is what the founder's row is there to avoid.
        $stranger = User::query()->create([
            'name' => 'حساب آخر',
            'email' => 'other@example.test',
            'password' => bcrypt('another-account-password'),
            'account_status' => 'active',
            'phone_verified_at' => now(),
        ]);

        $this->app['auth']->forgetGuards();

        $second = $this->withToken((string) $stranger->createToken('other')->plainTextToken)
            ->postJson('/api/v1/providers', [
                'provider_type' => 'clinic',
                'legal_name' => 'مركز ثانٍ',
                'display_name' => 'مركز ثانٍ',
                'name_ar' => 'مركز ثانٍ',
                'name_en' => 'Second',
                'country_code' => 'EG',
                'default_currency' => 'EGP',
            ])->assertCreated();

        $this->assertSame('pending', (string) $second->json('provider.status'));
    }
}
