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
 * Every row of the sidebar keeps its shape when the sidebar folds.
 *
 * The bullet it used to carry said nothing once the labels were hidden, so each row
 * now draws an icon of its own and keeps its label as the tooltip a folded row shows.
 */
final class SidebarIconsTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_every_row_draws_an_icon_and_keeps_its_label_as_a_tooltip(): void
    {
        $html = $this->supervisorPage();

        $labels = [
            __('app.nav.workspace'),
            __('app.nav.settings'),
            __('app.nav.settings_clinic'),
            __('app.nav.settings_branches'),
            __('app.nav.settings_specialties'),
            __('app.nav.settings_services'),
            __('app.nav.settings_notifications'),
            __('app.nav.team'),
            __('app.nav.finance'),
        ];

        foreach ($labels as $label) {
            $this->assertStringContainsString('title="'.$label.'"', $html);
        }

        // The bullet is gone: what a folded row shows is a drawn icon, one per row.
        $this->assertStringNotContainsString('<span class="dot"></span>', $html);
        $this->assertGreaterThanOrEqual(count($labels), substr_count($html, 'class="nav-icon"'));
    }

    public function test_the_sidebar_footer_carries_no_centre_name(): void
    {
        $html = $this->supervisorPage();

        preg_match('/<div class="sidebar-foot">(.*?)<\/div>/s', $html, $match);
        $footer = trim((string) preg_replace('/\s+/', ' ', $match[1] ?? ''));

        $this->assertStringNotContainsString('Fixture Clinic', $footer);
    }

    /** The shell as a supervisor sees it, on a centre whose name must not leak into the footer. */
    private function supervisorPage(): string
    {
        $provider = $this->makeProvider();
        $user = $this->makeUser();
        $membershipId = $this->makeMembership($provider, $user);

        DB::table('provider_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $provider,
            'membership_id' => $membershipId,
            'role' => 'provider_supervisor',
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs(User::query()->findOrFail($user));

        return (string) $this->get('/app')->assertOk()->getContent();
    }
}
