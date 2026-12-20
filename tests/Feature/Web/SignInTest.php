<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * One sign-in screen for every role.
 *
 * The screen proves the password and starts the session; it decides nothing about what
 * the person may do afterwards. A wrong password, an unknown address and an inactive
 * account are the three refusals, and only the last one says why.
 */
final class SignInTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_valid_password_starts_the_session_and_opens_the_workspace(): void
    {
        $user = $this->makeAccount('desk@example.test', 'correct-horse-battery');

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasNoErrors()
            ->assertRedirect(route('app.home'));

        $this->assertTrue(Auth::guard('web')->check());
        $this->assertSame($user->id, (string) Auth::guard('web')->id());
    }

    public function test_a_wrong_password_is_refused_without_saying_whether_the_account_exists(): void
    {
        $this->makeAccount('desk@example.test', 'correct-horse-battery');

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'not-the-password')
            ->call('signIn')
            ->assertHasErrors('email');

        Livewire::test(Login::class)
            ->set('email', 'nobody@example.test')
            ->set('password', 'not-the-password')
            ->call('signIn')
            ->assertHasErrors(['email' => 'The provided credentials are incorrect.']);

        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_an_inactive_account_cannot_sign_in(): void
    {
        $user = $this->makeAccount('desk@example.test', 'correct-horse-battery');
        $user->forceFill(['account_status' => 'suspended'])->save();

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'correct-horse-battery')
            ->call('signIn')
            ->assertHasErrors(['email' => 'This account is not active.']);

        $this->assertFalse(Auth::guard('web')->check());
    }

    public function test_a_wrong_password_answers_in_arabic_and_in_english(): void
    {
        $this->makeAccount('desk@example.test', 'correct-horse-battery');

        // The person picked Arabic, so the refusal is an Arabic sentence on an Arabic
        // screen, not an English one left over from the framework.
        app()->setLocale('ar');

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'not-the-password')
            ->call('signIn')
            ->assertHasErrors(['email' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.']);

        app()->setLocale('en');

        Livewire::test(Login::class)
            ->set('email', 'desk@example.test')
            ->set('password', 'not-the-password')
            ->call('signIn')
            ->assertHasErrors(['email' => 'The provided credentials are incorrect.']);
    }

    public function test_an_empty_field_answers_in_the_language_the_person_picked(): void
    {
        // The framework's own rules speak the same language: no English "required"
        // sentence lands on the Arabic screen.
        app()->setLocale('ar');

        Livewire::test(Login::class)
            ->set('email', '')
            ->set('password', '')
            ->call('signIn')
            ->assertHasErrors(['email' => 'البريد الإلكتروني مطلوب.']);
    }

    public function test_the_sign_in_screen_is_where_a_guest_is_sent(): void
    {
        $this->get('/app')->assertRedirect(route('login'));

        $this->get('/login')->assertOk()->assertSee(__('app.sign_in'));
    }

    public function test_the_language_switch_is_remembered(): void
    {
        $this->get('/locale/en')->assertRedirect();

        $this->assertSame('en', session('locale'));

        $this->get('/locale/ar')->assertRedirect();

        $this->assertSame('ar', session('locale'));

        $this->get('/locale/fr')->assertNotFound();
    }

    /**
     * A team account: the web signs in the clinic's people, so the fixture is one.
     */
    private function makeAccount(string $email, string $password): User
    {
        $user = User::query()->create([
            'name' => 'Front desk',
            'email' => $email,
            'password' => Hash::make($password),
            'account_status' => 'active',
        ]);

        $this->makeMembership($this->makeProvider(), (string) $user->id);

        return $user;
    }
}
