<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The language and the look an account carries for itself.
 *
 * These live on the account, not in one browser: a person who signs in at another
 * desk in the same clinic lands on the screens they chose. Every test here goes
 * over HTTP, because both clients read the same response.
 */
final class AccountPreferencesTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_an_account_that_never_chose_reads_the_defaults_the_screens_draw(): void
    {
        $token = $this->tokenForUser($this->makeUser());

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.preferences.locale', 'ar')
            ->assertJsonPath('user.preferences.theme', 'light')
            ->assertJsonPath('user.preferences.accent', 'brand');
    }

    public function test_a_choice_is_saved_and_read_back_by_the_same_account(): void
    {
        $userId = $this->makeUser();
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('preferences.locale', 'en')
            ->assertJsonPath('preferences.theme', 'light')
            ->assertJsonPath('preferences.accent', 'brand');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.preferences.locale', 'en');

        $this->assertSame('en', DB::table('users')->where('id', $userId)->value('locale'));
    }

    public function test_a_partial_choice_leaves_the_others_as_they_were(): void
    {
        $userId = $this->makeUser();
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['theme' => 'dark', 'accent' => 'teal'])
            ->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['locale' => 'en'])
            ->assertOk()
            ->assertJsonPath('preferences.locale', 'en')
            ->assertJsonPath('preferences.theme', 'dark')
            ->assertJsonPath('preferences.accent', 'teal');
    }

    public function test_an_empty_body_changes_nothing(): void
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['locale' => 'en', 'theme' => 'dark']);
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', [])
            ->assertOk()
            ->assertJsonPath('preferences.locale', 'en')
            ->assertJsonPath('preferences.theme', 'dark');

        $this->assertSame('en', DB::table('users')->where('id', $userId)->value('locale'));
    }

    /**
     * The older screens wrote `ar-EG` and a wider colour set into these columns, and
     * those rows are still read: the legacy value is normalized on the way out, never
     * rewritten on the way in.
     */
    public function test_a_legacy_value_is_read_as_the_one_the_new_screens_speak(): void
    {
        $userId = $this->makeUser();
        DB::table('users')->where('id', $userId)->update(['locale' => 'ar-EG', 'accent' => 'peach']);
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.preferences.locale', 'ar')
            ->assertJsonPath('user.preferences.accent', 'peach');
    }

    public function test_a_value_the_screens_cannot_draw_is_refused_and_nothing_is_written(): void
    {
        $userId = $this->makeUser();
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['locale' => 'fr'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('locale');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['theme' => 'sepia'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('theme');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['accent' => 'purple'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('accent');

        $row = DB::table('users')->where('id', $userId)->first();
        $this->assertNull($row->locale);
        $this->assertNull($row->theme);
        $this->assertNull($row->accent);
    }

    public function test_two_accounts_on_the_same_clinic_keep_their_own_choices(): void
    {
        $first = $this->makeUser();
        $second = $this->makeUser();
        $firstToken = $this->tokenForUser($first);
        $secondToken = $this->tokenForUser($second);

        $this->asAccount($firstToken)
            ->patchJson('/api/v1/auth/me/preferences', ['locale' => 'en', 'accent' => 'ink'])
            ->assertOk();

        $this->asAccount($secondToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.preferences.locale', 'ar')
            ->assertJsonPath('user.preferences.accent', 'brand');

        $this->asAccount($secondToken)
            ->patchJson('/api/v1/auth/me/preferences', ['theme' => 'dark'])
            ->assertOk();

        $this->asAccount($firstToken)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('user.preferences.locale', 'en')
            ->assertJsonPath('user.preferences.theme', 'light')
            ->assertJsonPath('user.preferences.accent', 'ink');
    }

    /**
     * The route writes the caller's own row and nothing else: a body that names
     * another account, or an account-level status, changes neither.
     */
    public function test_the_body_cannot_reach_another_account_or_the_account_status(): void
    {
        $userId = $this->makeUser();
        $otherId = $this->makeUser();
        $token = $this->tokenForUser($userId);

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', [
                'locale' => 'en',
                'user_id' => $otherId,
                'id' => $otherId,
                'account_status' => 'suspended',
                'name' => 'Renamed',
            ])
            ->assertOk()
            ->assertJsonPath('preferences.locale', 'en');

        $other = DB::table('users')->where('id', $otherId)->first();
        $this->assertNull($other->locale);
        $this->assertSame('active', $other->account_status);

        $mine = DB::table('users')->where('id', $userId)->first();
        $this->assertSame('en', $mine->locale);
        $this->assertSame('active', $mine->account_status);
        $this->assertSame('Fixture User', $mine->name);
    }

    public function test_a_request_without_a_session_is_refused(): void
    {
        $this->patchJson('/api/v1/auth/me/preferences', ['locale' => 'en'])->assertStatus(401);
    }

    public function test_a_revoked_token_cannot_change_a_choice(): void
    {
        $userId = $this->makeUser();
        $token = $this->tokenForUser($userId);

        DB::table('personal_access_tokens')->delete();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->patchJson('/api/v1/auth/me/preferences', ['locale' => 'en'])
            ->assertStatus(401);

        $this->assertNull(DB::table('users')->where('id', $userId)->value('locale'));
    }

    /**
     * Speak as one account. The resolved guard is dropped first: this test client keeps
     * one application across requests, so a guard would otherwise answer for the
     * account it already resolved.
     */
    private function asAccount(string $token): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$token);
    }

    private function tokenForUser(string $userId): string
    {
        return User::query()->findOrFail($userId)->createToken('test')->plainTextToken;
    }
}
