<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\FirstSignIn;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The first sign-in on the web: the number, the code, the password - in that order,
 * decided by the server.
 */
final class FirstSignInTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const TEMPORARY = 'Temporary!Passw0rd';

    private const CHOSEN = 'MyOwn!Passw0rd2026';

    private const PHONE = '+201001234567';

    private function heldAccount(?string $phone = self::PHONE): User
    {
        $user = User::query()->create([
            'name' => 'New Member',
            'email' => 'held.'.strtolower((string) bin2hex(random_bytes(4))).'@clinic.test',
            'phone' => $phone,
            'password' => Hash::make(self::TEMPORARY),
            'account_status' => 'active',
        ]);

        DB::table('users')->where('id', (string) $user->id)->update(['password_change_required' => true]);

        return $user->refresh();
    }

    public function test_the_screen_opens_on_the_number_and_the_password_screen_sends_the_member_here(): void
    {
        $user = $this->heldAccount();

        $this->actingAs($user)->get('/onboarding')->assertOk();

        $this->actingAs($user)
            ->get('/password/change')
            ->assertRedirect(route('onboarding'));
    }

    public function test_the_code_then_the_password_releases_the_account(): void
    {
        $user = $this->heldAccount();

        $this->actingAs($user);

        $component = Livewire::test(FirstSignIn::class)->assertSet('step', 'phone');

        $component->call('sendCode')->assertSet('step', 'code');

        $code = (string) $component->get('demoCode');

        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $code);

        $component->set('code', $code)
            ->call('confirmCode')
            ->assertSet('step', 'password');

        $component->set('password', self::CHOSEN)
            ->set('passwordConfirmation', self::CHOSEN)
            ->call('savePassword')
            ->assertRedirect(route('app.home'));

        $fresh = User::query()->findOrFail((string) $user->id);

        $this->assertFalse((bool) $fresh->password_change_required);
        $this->assertNotNull($fresh->phone_verified_at);
        $this->assertTrue(Hash::check(self::CHOSEN, (string) $fresh->password));
    }

    public function test_the_password_step_is_refused_while_the_number_has_not_answered(): void
    {
        $user = $this->heldAccount();

        $this->actingAs($user);

        Livewire::test(FirstSignIn::class)
            ->set('password', self::CHOSEN)
            ->set('passwordConfirmation', self::CHOSEN)
            ->call('savePassword')
            ->assertSet('step', 'phone')
            ->assertSet('refusal', __('app.first_sign_in.phone_first'));

        $fresh = User::query()->findOrFail((string) $user->id);

        $this->assertTrue((bool) $fresh->password_change_required);
        $this->assertTrue(Hash::check(self::TEMPORARY, (string) $fresh->password));
    }

    public function test_an_account_with_no_number_opens_on_the_number_step(): void
    {
        $user = $this->heldAccount(null);

        $this->actingAs($user);

        // The number is the first step on the web even when the account carries none:
        // the clinic made the account, so the number is the person's to give.
        Livewire::test(FirstSignIn::class)->assertSet('step', 'phone');
    }

    public function test_a_member_with_no_number_is_asked_for_one_and_it_is_kept(): void
    {
        $provider = $this->makeProvider();
        $user = $this->heldAccount(null);
        $this->makeMembership($provider, (string) $user->id);

        $this->actingAs($user->refresh());

        // The clinic made this account, so the number on it may be nobody's yet: the
        // person it belongs to types it, and it is kept before a code is sent to it.
        Livewire::test(FirstSignIn::class)
            ->assertSet('step', 'phone')
            ->set('phone', '01098765432')
            ->call('sendCode')
            ->assertSet('step', 'code');

        $this->assertNotNull(DB::table('users')->where('id', (string) $user->id)->value('phone'));
    }

    public function test_a_number_that_is_not_a_mobile_is_refused(): void
    {
        $provider = $this->makeProvider();
        $user = $this->heldAccount(null);
        $this->makeMembership($provider, (string) $user->id);

        $this->actingAs($user->refresh());

        Livewire::test(FirstSignIn::class)
            ->set('phone', '123')
            ->call('sendCode')
            ->assertSet('refusal', __('app.first_sign_in.phone_invalid'));
    }

    public function test_a_released_account_is_sent_to_the_workspace(): void
    {
        $user = $this->heldAccount(null);

        DB::table('users')->where('id', (string) $user->id)->update(['password_change_required' => false]);

        $this->actingAs($user->refresh());

        Livewire::test(FirstSignIn::class)->assertRedirect(route('app.home'));
    }
}
