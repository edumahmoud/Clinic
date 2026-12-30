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
 * Confirmed at the centre, not on the phone.
 *
 * The owner's decision (2026-12-30): the desk records the confirmation it actually has -
 * a person standing at the door - instead of the phone state, so the visit never claims a
 * call nobody made. «مؤكد هاتفيًا» keeps its meaning for the call centre, and this is a
 * state of its own, with the name of whoever recorded it and the moment they did.
 */
final class ConfirmationInPersonApiTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_the_desk_confirms_a_person_at_the_door_without_a_call(): void
    {
        $context = $this->context();
        $desk = $this->actingAsDesk($context);

        $this->postJson($this->url($context))
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed_in_person')
            ->assertJsonPath('previous', 'booked');

        $row = DB::table('appointments')->where('id', $context['appointment'])->first();
        $this->assertSame('confirmed_in_person', (string) $row->confirmation_state);
        // Who and when: the record names the person who pressed it, not a call.
        $this->assertSame($desk, (string) $row->confirmation_updated_by_user_id);
        $this->assertNotNull($row->confirmation_updated_at);

        $this->assertSame(
            1,
            DB::table('provider_audit_log')
                ->where('action', 'appointment.confirmation.confirmed_in_person')
                ->where('entity_id', $context['appointment'])
                ->count(),
        );
    }

    public function test_no_patient_message_is_sent_for_a_person_standing_at_the_desk(): void
    {
        $context = $this->context();
        $this->actingAsDesk($context);

        $this->postJson($this->url($context))->assertOk();

        // The phone yes sends the patient a message about a visit they are not at. The
        // desk's yes is said to their face; pushing a notification for it would be a
        // second, needless telling.
        $this->assertSame(
            0,
            DB::table('outbox_events')->where('aggregate_id', $context['appointment'])->count(),
        );
    }

    public function test_a_booking_the_desk_took_is_confirmed_here_and_refused_by_the_phone_route(): void
    {
        $context = $this->context();

        // A booking taken at the desk: the phone line never spoke to this patient, so
        // the phone route refuses it and this one is exactly what it is for.
        DB::table('appointments')->where('id', $context['appointment'])->update(['booking_channel' => 'reception']);

        // The phone route answers the call centre's grant, so it is a caller who hears
        // why this booking is not theirs to confirm.
        $this->actingAsCallCenter($context);

        $this->postJson('/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirm-booking')
            ->assertStatus(409)
            ->assertJsonPath('reason', 'phone_confirmation_needs_a_phone_booking');

        $this->actingAsDesk($context);

        $this->postJson($this->url($context))
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed_in_person');
    }

    public function test_a_false_phone_record_on_a_desk_booking_is_corrected_to_the_honest_one(): void
    {
        $context = $this->context();
        DB::table('appointments')->where('id', $context['appointment'])->update([
            'booking_channel' => 'reception',
            'confirmation_state' => 'confirmed',
        ]);

        $this->actingAsDesk($context);

        $this->postJson($this->url($context))
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed_in_person')
            ->assertJsonPath('previous', 'confirmed');
    }

    public function test_a_member_with_no_booking_grant_is_refused(): void
    {
        $context = $this->context();
        $user = $this->makeUser();
        $this->makeMembership($context['provider'], $user);
        $this->authenticate($user);

        $this->postJson($this->url($context))
            ->assertStatus(403)
            ->assertJsonPath('reason', 'booking_capability_required');

        $this->assertSame(
            'booked',
            (string) DB::table('appointments')->where('id', $context['appointment'])->value('confirmation_state'),
        );
    }

    public function test_a_grant_made_for_one_branch_answers_for_that_branch(): void
    {
        $context = $this->context();

        // Reception at this centre holds its grants on one branch, not provider-wide. The
        // request names no branch: the visit does, and that is the branch the grant is
        // checked against.
        $user = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $user);
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'reception']);
        DB::table('provider_capability_assignments')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'membership_id' => $membership,
            'capability' => 'booking',
            'branch_id' => $context['branch'],
            'status' => 'active',
            'starts_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->authenticate($user);

        $this->postJson($this->url($context))
            ->assertOk()
            ->assertJsonPath('confirmation_state', 'confirmed_in_person');
    }

    public function test_a_visit_that_ended_is_not_confirmed(): void
    {
        $context = $this->context();
        DB::table('appointments')->where('id', $context['appointment'])->update(['status' => 'cancelled_by_patient']);

        $this->actingAsDesk($context);

        $this->postJson($this->url($context))
            ->assertStatus(409)
            ->assertJsonPath('reason', 'visit_not_live');
    }

    public function test_the_visit_read_says_in_person_and_offers_the_desks_own_button(): void
    {
        $context = $this->context();
        DB::table('appointments')->where('id', $context['appointment'])->update(['booking_channel' => 'reception']);

        $this->actingAsDesk($context);

        $this->postJson($this->url($context))->assertOk();

        $response = $this->getJson('/api/v1/providers/'.$context['provider'].'/appointments?branch_id='.$context['branch']);
        $response->assertOk();

        $visit = collect($response->json('data'))
            ->firstWhere('id', $context['appointment']);

        $this->assertNotNull($visit, 'the visit is in the list the console draws');
        $this->assertSame('confirmed_in_person', $visit['confirmation_state']);
        $this->assertNotSame('', (string) ($visit['confirmation_updated_by_name'] ?? ''));
        $this->assertFalse($visit['can']['confirm_in_person'], 'a visit already recorded in person has nothing left to record');
    }

    /**
     * @return array<string, string>
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-12-09 09:00:00');
        $patient = $this->makePatient();
        $appointment = $this->makeAppointment($provider, $branch, $offering, $doctor, $patient, $slot, '2027-12-09 09:00:00');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'appointment' => $appointment,
        ];
    }

    /**
     * Reception: the door's post, with the two grants the door holds.
     *
     * @param  array<string, string>  $context
     */
    private function actingAsDesk(array $context): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $user);
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'reception']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'booking');
        $this->makeCapabilityGrant($context['provider'], $membership, 'operations');
        $this->authenticate($user);

        return $user;
    }

    /**
     * The phone line: `booking` and `calls`, which is who the phone route answers.
     *
     * @param  array<string, string>  $context
     */
    private function actingAsCallCenter(array $context): string
    {
        $user = $this->makeUser();
        $membership = $this->makeMembership($context['provider'], $user);
        DB::table('provider_memberships')->where('id', $membership)->update(['post' => 'call_center']);
        $this->makeCapabilityGrant($context['provider'], $membership, 'booking');
        $this->makeCapabilityGrant($context['provider'], $membership, 'calls');
        $this->authenticate($user);

        return $user;
    }

    private function authenticate(string $userId): void
    {
        $this->app['auth']->forgetGuards();

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('confirmation-in-person-test')->plainTextToken);
    }

    /**
     * @param  array<string, string>  $context
     */
    private function url(array $context): string
    {
        return '/api/v1/providers/'.$context['provider'].'/appointments/'.$context['appointment'].'/confirmed-in-person';
    }
}
