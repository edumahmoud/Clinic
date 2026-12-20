<?php

declare(strict_types=1);

namespace Tests\Feature\Web;

use App\Livewire\ClinicAdmin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The settings open as five pages, one section each, under one sidebar entry. Every page
 * is the same setup screen on one section, and the old admin URL still shows all of it.
 */
final class SettingsScreenTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_settings_open_on_the_clinic_details(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        $this->get('/app/settings')
            ->assertOk()
            ->assertSee('wire:submit="saveLogo"', false)
            ->assertDontSee('id="serviceCode"', false)
            ->assertSee('/app/branches', false);
    }

    public function test_the_logo_upload_is_one_field_that_names_the_file_inside_it(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        // The upload is a place, not a button beside a grey box: the field is the label
        // the picker opens from, and the chosen file's name is written inside it.
        $this->get('/app/settings')
            ->assertOk()
            ->assertSee('<label class="file-field" for="logo-file">', false)
            ->assertSee('class="file-mark"', false)
            ->assertSee('class="file-text"', false)
            ->assertSee(__('app.admin.no_file_chosen'));
    }

    public function test_each_section_shows_its_own_card_and_no_other(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        // Each part of the setup is its own page and its own URL, and none of them
        // names the clinic's id.
        $sections = [
            '/app/settings' => 'wire:submit="saveLogo"',
            '/app/branches' => 'id="branchCode"',
            '/app/specialties' => 'id="specialtyName"',
            '/app/services' => 'id="serviceCode"',
            '/app/settings/notifications' => 'id="reminderHours"',
        ];

        foreach ($sections as $section => $marker) {
            $response = $this->get($section)->assertOk();
            $response->assertSee($marker, false);

            foreach ($sections as $other => $otherMarker) {
                if ($other === $section) {
                    continue;
                }

                $response->assertDontSee($otherMarker, false);
            }
        }
    }

    public function test_the_team_page_is_the_people_screen_and_nothing_else(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        // Every part of the setup has its own page: the team page is the people, and the
        // clinic's details, its branches, its services and its reminders are elsewhere.
        $this->get('/app/team')
            ->assertOk()
            ->assertSee('id="memberEmail"', false)
            ->assertDontSee('wire:submit="saveLogo"', false)
            ->assertDontSee('id="branchCode"', false)
            ->assertDontSee('id="serviceCode"', false)
            ->assertDontSee('id="reminderHours"', false);
    }

    public function test_the_old_urls_send_the_person_to_the_pages_that_hold_them(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        // A link written before the URLs lost their ids still answers, and it lands on
        // the page that now holds what it asked for.
        $this->get('/app/admin/'.$provider)->assertRedirect('/app/team');
        $this->get('/app/settings/clinic')->assertRedirect('/app/settings');
        $this->get('/app/settings/branches')->assertRedirect('/app/branches');
        $this->get('/app/settings/specialties')->assertRedirect('/app/specialties');
        $this->get('/app/settings/services')->assertRedirect('/app/services');
        // The reminders keep their own path, which never carried an id.
        $this->get('/app/settings/notifications')->assertOk();
    }

    public function test_a_plain_member_cannot_open_the_settings(): void
    {
        $provider = $this->makeProvider();
        $member = $this->makeUser();
        $this->makeMembership($provider, $member);
        $this->actingAs(User::query()->findOrFail($member));

        $this->get('/app/settings')->assertForbidden();
        $this->get('/app/services')->assertForbidden();
    }

    public function test_the_clinic_saves_its_reminder_hours_in_order(): void
    {
        $provider = $this->makeProvider();
        $this->actingAs(User::query()->findOrFail($this->supervisorFor($provider)));

        Livewire::test(ClinicAdmin::class, ['provider' => $provider, 'section' => 'notifications'])
            ->set('reminderHours', '24, 2, 24')
            ->call('saveReminderHours')
            ->assertSee(__('app.admin.reminder_hours_saved'))
            ->assertSet('reminderHours', '2, 24');

        $this->assertSame(
            [2, 24],
            json_decode((string) DB::table('providers')->where('id', $provider)->value('reminder_hours'), true)
        );

        Livewire::test(ClinicAdmin::class, ['provider' => $provider, 'section' => 'notifications'])
            ->set('reminderHours', '0, 500')
            ->call('saveReminderHours')
            ->assertSee(__('app.admin.reminder_hours_invalid'));

        $this->assertSame(
            [2, 24],
            json_decode((string) DB::table('providers')->where('id', $provider)->value('reminder_hours'), true)
        );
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
}
