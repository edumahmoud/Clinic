<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * The link on the wall: what it opens, and everything it must not.
 *
 * A monitor by a door cannot hold a session, so it holds a link instead. That makes the
 * link a public door on a production deployment, and these are the promises that keep it a
 * door to one room: one branch's day and nothing else, no patient name or number, hashed
 * at rest, shown once, revocable per device, read-only, and quiet when it is not a link.
 */
final class DisplayLinkApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    private const PATIENT_NAME = 'منى فؤاد';

    public function test_a_link_opens_its_own_branchs_day_and_nothing_else(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();

        $mainRef = $this->visit($provider, $main, '10:00:00');
        $otherRef = $this->visit($provider, $other, '11:00:00');

        $token = $this->issue($manager, $provider, $main);

        $answer = $this->getJson('/api/v1/display/'.$token)->assertOk();

        // Exactly the five things a wall reads, and the rows of one branch.
        $this->assertSame(['provider', 'branch', 'date', 'rows', 'read_at'], array_keys($answer->json()));
        $this->assertSame(['reference', 'doctor', 'state', 'starts_at', 'checked_in_at', 'started_at'], array_keys($answer->json('rows.0')));

        $references = array_column($answer->json('rows'), 'reference');

        $this->assertContains($mainRef, $references);
        $this->assertNotContains($otherRef, $references);

        // Nothing about a person: no name, no number, no price.
        $body = $answer->getContent();
        $this->assertStringNotContainsString(self::PATIENT_NAME, $body);
        $this->assertStringNotContainsString('0100', $body);
        $this->assertStringNotContainsString('price', $body);
        $this->assertStringNotContainsString('patient', $body);
    }

    public function test_the_token_is_stored_hashed_and_shown_once(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();
        $this->authenticate($manager);

        $created = $this->postJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens', [
            'label' => 'استقبال الفرع الرئيسي',
        ])->assertCreated();

        $token = (string) $created->json('token');

        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), DB::table('provider_display_tokens')->value('token_hash'));

        // The plaintext is nowhere in the row.
        $row = (array) DB::table('provider_display_tokens')->first();
        $this->assertStringNotContainsString($token, implode('|', array_map(static fn ($value): string => (string) $value, $row)));

        // The list of devices does not carry it either.
        $listed = $this->getJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens')->assertOk();
        $this->assertStringNotContainsString($token, $listed->getContent());

        // A second link is a second link: it does not reveal the first.
        $second = (string) $this->postJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens', [
            'label' => 'شاشة ثانية',
        ])->assertCreated()->json('token');

        $this->assertNotSame($token, $second);
    }

    public function test_revoking_one_branch_leaves_the_other_working(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();

        $first = $this->issue($manager, $provider, $main);
        $second = $this->issue($manager, $provider, $other);

        $this->getJson('/api/v1/display/'.$first)->assertOk();
        $this->getJson('/api/v1/display/'.$second)->assertOk();

        $id = (string) DB::table('provider_display_tokens')->where('token_hash', hash('sha256', $first))->value('id');

        $this->deleteJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens/'.$id)->assertOk();

        // The revoked screen is refused on its next request, not after a cache window.
        $this->getJson('/api/v1/display/'.$first)->assertNotFound();
        $this->getJson('/api/v1/display/'.$second)->assertOk();
    }

    public function test_anything_that_is_not_a_live_link_is_not_a_link(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();

        $this->getJson('/api/v1/display/'.str_repeat('a', 64))->assertNotFound();
        $this->getJson('/api/v1/display/short')->assertNotFound();
        $this->getJson('/api/v1/display/'.str_repeat('z', 64))->assertNotFound();
    }

    public function test_the_link_is_read_only(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();
        $token = $this->issue($manager, $provider, $main);

        $this->postJson('/api/v1/display/'.$token)->assertStatus(405);
        $this->deleteJson('/api/v1/display/'.$token)->assertStatus(405);
    }

    public function test_a_branch_that_is_no_longer_active_stops_answering(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();
        $token = $this->issue($manager, $provider, $main);

        DB::table('branches')->where('id', $main)->update(['status' => 'suspended']);

        $this->getJson('/api/v1/display/'.$token)->assertNotFound();
    }

    public function test_the_screen_is_recorded_as_alive_without_recording_the_room(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();
        $this->visit($provider, $main, '10:00:00');
        $token = $this->issue($manager, $provider, $main);

        $this->assertNull(DB::table('provider_display_tokens')->value('last_seen_at'));

        $this->getJson('/api/v1/display/'.$token)->assertOk();

        $this->assertNotNull(DB::table('provider_display_tokens')->value('last_seen_at'));
    }

    public function test_only_the_manager_makes_or_revokes_a_link(): void
    {
        [$provider, $main] = $this->centre();

        $member = $this->makeUser();
        $membership = $this->makeMembership($provider, $member);
        $this->makeCapabilityGrant($provider, $membership, 'operations');
        $this->authenticate($member);

        $this->postJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens', ['label' => 'شاشة'])
            ->assertForbidden();
        $this->getJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens')->assertForbidden();

        $this->assertSame(0, DB::table('provider_display_tokens')->count());
    }

    public function test_a_link_for_one_centres_branch_is_not_a_link_for_anothers(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();
        $this->authenticate($manager);

        $foreign = $this->makeProvider();
        $foreignBranch = $this->makeBranch($foreign, 'FAR');

        // The manager of one centre cannot mint a link for another centre's branch.
        $this->postJson('/api/v1/providers/'.$provider.'/branches/'.$foreignBranch.'/display-tokens', ['label' => 'شاشة'])
            ->assertNotFound();
    }

    /**
     * A centre with two branches, a doctor, a patient and a manager.
     *
     * @return array{0: string, 1: string, 2: string, 3: string}
     */
    public function test_a_record_can_be_deleted_and_the_link_stops_working(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();

        $token = $this->issue($manager, $provider, $main);
        $kept = $this->issue($manager, $provider, $main);
        $this->issue($manager, $provider, $other);

        $id = (string) DB::table('provider_display_tokens')->where('token_hash', hash('sha256', $token))->value('id');

        $answer = $this->deleteJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens/'.$id.'/record')->assertOk();

        // The deleted one is gone from the list, the other screen of the same branch is
        // still there, and the wall holding the deleted link reads nothing.
        $labels = array_column($answer->json('tokens'), 'id');
        $this->assertNotContains($id, $labels);
        $this->assertCount(1, $labels);
        $this->getJson('/api/v1/display/'.$token)->assertNotFound();
        $this->getJson('/api/v1/display/'.$kept)->assertOk();
    }

    public function test_the_whole_list_can_be_deleted_at_once(): void
    {
        [$provider, $main, $other, $manager] = $this->centre();

        $this->issue($manager, $provider, $main);
        $this->issue($manager, $provider, $main);
        $elsewhere = $this->issue($manager, $provider, $other);

        $answer = $this->deleteJson('/api/v1/providers/'.$provider.'/branches/'.$main.'/display-tokens')->assertOk();

        $this->assertSame(2, $answer->json('deleted'));
        $this->assertSame([], $answer->json('tokens'));
        $this->assertSame(1, DB::table('provider_display_tokens')->where('branch_id', $other)->count());
        $this->getJson('/api/v1/display/'.$elsewhere)->assertOk();
    }

    private function centre(): array
    {
        $provider = $this->makeProvider();
        $main = $this->makeBranch($provider, 'MAIN');
        $other = $this->makeBranch($provider, 'SECOND');

        $doctorUser = $this->makeUser();
        DB::table('users')->where('id', $doctorUser)->update(['name' => 'هيثم بكري']);
        $doctor = $this->makeDoctorProfile($doctorUser);
        $service = $this->makeService($provider);

        $this->offering = $this->makeOffering($provider, $main, $doctor, $service);
        $this->doctor = $doctor;
        $this->service = $service;

        $patientUser = $this->makeRegisteredPatient('+201000000999');
        DB::table('users')->where('id', $patientUser)->update(['name' => self::PATIENT_NAME]);
        $this->patient = $this->makePatient($patientUser);

        $manager = $this->makeUser();
        $membership = $this->makeMembership($provider, $manager);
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

        return [$provider, $main, $other, $manager];
    }

    private ?string $offering = null;

    private ?string $doctor = null;

    private ?string $service = null;

    private ?string $patient = null;

    /** A visit today, in the branch's own day. */
    private function visit(string $provider, string $branch, string $clock): string
    {
        $day = CarbonImmutable::now('Africa/Cairo')->toDateString();

        $id = $this->makeAppointment(
            $provider,
            $branch,
            (string) $this->offering,
            (string) $this->doctor,
            (string) $this->patient,
            null,
            $day.' '.$clock,
        );

        return (string) DB::table('appointments')->where('id', $id)->value('booking_reference');
    }

    private function issue(string $manager, string $provider, string $branch): string
    {
        $this->authenticate($manager);

        return (string) $this->postJson('/api/v1/providers/'.$provider.'/branches/'.$branch.'/display-tokens', [
            'label' => 'شاشة الاستقبال',
        ])->assertCreated()->json('token');
    }

    private function authenticate(string $userId): void
    {
        $user = User::query()->findOrFail($userId);

        $this->app['auth']->forgetGuards();

        $this->withToken((string) $user->createToken('display-link-test')->plainTextToken);
    }
}
