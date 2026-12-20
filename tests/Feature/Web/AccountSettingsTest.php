<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\AccountSettings;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The account's own screen: the person changes their name, their picture, their
 * password, the language and the look - and nothing here touches the clinic.
 */
final class AccountSettingsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_screen_carries_the_name_the_picture_the_password_and_the_look(): void
    {
        $this->actingAs($this->member());

        $this->get('/app/account')
            ->assertOk()
            ->assertSee('id="account-name"', false)
            ->assertSee('id="account-photo"', false)
            ->assertSee('id="account-password"', false)
            ->assertSee('data-accent-choice="teal"', false)
            ->assertSee('wire:click="saveLanguage(\'en\')"', false);
    }

    public function test_the_name_the_header_carries_is_the_one_saved(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(AccountSettings::class)
            ->set('name', 'منى فؤاد')
            ->call('saveName')
            ->assertSet('name', 'منى فؤاد');

        $this->assertSame('منى فؤاد', (string) DB::table('users')->where('id', $user->id)->value('name'));
    }

    public function test_a_wrong_current_password_is_refused_and_the_stored_one_stands(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(AccountSettings::class)
            ->set('currentPassword', 'not-the-password')
            ->set('password', 'AnotherPassword2026!')
            ->set('passwordConfirmation', 'AnotherPassword2026!')
            ->call('savePassword')
            ->assertSet('refusal', __('app.password_change.invalid'));

        $this->assertTrue(Hash::check('ClinicFlow2026!', (string) DB::table('users')->where('id', $user->id)->value('password')));
    }

    public function test_the_right_current_password_changes_it_and_drops_the_old_tokens(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => (string) $user->id,
            'name' => 'app',
            'token' => hash('sha256', 'old-token'),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Livewire::test(AccountSettings::class)
            ->set('currentPassword', 'ClinicFlow2026!')
            ->set('password', 'AnotherPassword2026!')
            ->set('passwordConfirmation', 'AnotherPassword2026!')
            ->call('savePassword');

        $this->assertTrue(Hash::check('AnotherPassword2026!', (string) DB::table('users')->where('id', $user->id)->value('password')));
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', (string) $user->id)->count());
    }

    public function test_the_language_is_kept_on_the_account_and_in_the_session(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(AccountSettings::class)->call('saveLanguage', 'en');

        $this->assertSame('en', (string) DB::table('users')->where('id', $user->id)->value('locale'));
        $this->assertSame('en', session('locale'));
    }

    public function test_a_language_the_screens_are_not_written_in_is_refused(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(AccountSettings::class)
            ->call('saveLanguage', 'fr')
            ->assertSet('refusal', __('app.account.language_refused'));

        $this->assertNull(DB::table('users')->where('id', $user->id)->value('locale'));
    }

    public function test_the_look_is_kept_on_the_account_and_drawn_on_the_page(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(AccountSettings::class)
            ->set('theme', 'dark')
            ->set('accent', 'teal')
            ->call('saveAppearance');

        $row = DB::table('users')->where('id', $user->id)->first(['theme', 'accent']);
        $this->assertSame('dark', (string) $row->theme);
        $this->assertSame('teal', (string) $row->accent);

        // The look lives on the <html> element, so the page has to draw it there.
        // The signed-in instance is re-read, as the next request would read it.
        $this->actingAs(User::query()->findOrFail($user->id));

        $this->get('/app/account')
            ->assertOk()
            ->assertSee('data-theme="dark"', false)
            ->assertSee('data-accent="teal"', false);
    }

    public function test_the_picture_is_kept_in_the_row_and_served_to_its_owner(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/wD/AL0AAAAASUVORK5CYII=',
            true
        );

        Livewire::test(AccountSettings::class)
            ->set('photo', UploadedFile::fake()->createWithContent('me.png', $png))
            ->call('savePhoto');

        $row = DB::table('user_avatars')->where('user_id', (string) $user->id)->first();
        $this->assertNotNull($row);
        $this->assertSame(strlen($png), (int) $row->byte_size);

        $response = $this->get(route('account.avatar'));
        $response->assertOk();
        $this->assertSame(strlen($png), strlen((string) $response->getContent()));
    }

    public function test_another_account_never_gets_this_picture(): void
    {
        $owner = $this->member();
        $this->actingAs($owner);

        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/wD/AL0AAAAASUVORK5CYII=',
            true
        );

        Livewire::test(AccountSettings::class)
            ->set('photo', UploadedFile::fake()->createWithContent('me.png', $png))
            ->call('savePhoto');

        $this->actingAs($this->member());

        $this->get(route('account.avatar'))->assertNotFound();
    }

    /** A signed-in member with a password of their own: the account screen is theirs. */
    private function member(): User
    {
        $id = $this->makeUser();

        DB::table('users')->where('id', $id)->update([
            'password' => Hash::make('ClinicFlow2026!'),
        ]);

        return User::query()->findOrFail($id);
    }
}
