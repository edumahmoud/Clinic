<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The web routes as the browser meets them: the session middleware, `auth`, the account
 * check and the gate each screen carries.
 *
 * The component tests call the components directly; this one proves the wiring around
 * them, which is where a missing middleware or a wrong route name would hide.
 */
final class WebRoutesTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_every_screen_opens_for_the_person_whose_grants_cover_it(): void
    {
        $context = $this->context();

        $this->get('/app')->assertOk();
        $this->get('/app/desk/'.$context['provider'].'/'.$context['branch'])->assertOk();
        $this->get('/app/team')->assertOk();
        $this->get('/app/finance/'.$context['provider'])->assertOk();
        // An old uuid link lands on the slug it now names.
        $this->followingRedirects()->get('/app/schedule/'.$context['provider'].'/'.$context['offering'])->assertOk();
    }

    public function test_a_guest_is_sent_to_the_sign_in_screen_by_every_screen(): void
    {
        $context = $this->context(signedIn: false);

        foreach ([
            '/app',
            '/app/desk/'.$context['provider'].'/'.$context['branch'],
            '/app/team',
            '/app/finance/'.$context['provider'],
            '/app/schedule/'.$context['provider'].'/'.$context['offering'],
            '/app/desk/'.$context['provider'].'/booking',
        ] as $path) {
            $this->get($path)->assertRedirect(route('login'));
        }
    }

    public function test_signing_out_ends_the_session(): void
    {
        $context = $this->context();

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get('/app')->assertRedirect(route('login'));
    }

    /**
     * @return array<string, string>
     */
    private function context(bool $signedIn = true): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        $user = $this->makeUser();
        $membership = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membership,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($signedIn) {
            $this->actingAs(User::query()->findOrFail($user));
        }

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'user' => $user,
        ];
    }
}
