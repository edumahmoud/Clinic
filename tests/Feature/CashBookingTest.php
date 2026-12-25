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
 * A visit paid for in cash at the centre.
 *
 * The patient picks the slot and books; the money is owed, not taken. So the three
 * things that must hold are: the booking is confirmed at once with no gateway in the
 * way, the obligation is recorded as unpaid with cash as its method, and the visit
 * turns up in the patient's own list carrying that method back to the screen.
 */
final class CashBookingTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_cash_booking_is_confirmed_and_owes_the_money_at_the_desk(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $response = $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'cash-booking-1'],
        );

        $response->assertCreated();
        $response->assertJsonPath('status', 'confirmed');
        $response->assertJsonPath('payment_method', 'cash');
        $response->assertJsonPath('payment_status', 'unpaid');

        $appointmentId = (string) $response->json('appointment_id');

        $obligation = DB::table('payment_obligations')->where('appointment_id', $appointmentId)->first();

        $this->assertNotNull($obligation, 'A confirmed visit must carry what it costs.');
        $this->assertSame('cash', (string) $obligation->payment_method);
        $this->assertSame('unpaid', (string) $obligation->state);
        $this->assertSame(25000, (int) $obligation->amount_minor);
    }

    public function test_the_patients_own_list_says_the_visit_is_paid_at_the_centre(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $created = $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'cash-booking-2'],
        )->assertCreated();

        $appointmentId = (string) $created->json('appointment_id');

        $list = $this->getJson('/api/v1/me/appointments');

        $list->assertOk();
        $list->assertJsonPath('data.0.id', $appointmentId);
        $list->assertJsonPath('data.0.payment_method', 'cash');
        $list->assertJsonPath('data.0.payment_status', 'unpaid');
        $list->assertJsonPath('data.0.payment_note', __('app.payment_method.cash'));

        $single = $this->getJson('/api/v1/me/appointments/'.$appointmentId);

        $single->assertOk();
        $single->assertJsonPath('appointment.payment_method', 'cash');
        $single->assertJsonPath('appointment.payment_note', __('app.payment_method.cash'));
    }

    /**
     * @return array{provider: string, branch: string, doctor: string, offering: string, slot: string, patient: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);
        // A slot far enough ahead that the patient's upcoming list holds it.
        $slot = $this->makeSlot($provider, $branch, $offering, 1, '2027-06-01 09:00:00');

        return [
            'provider' => $provider,
            'branch' => $branch,
            'doctor' => $doctor,
            'offering' => $offering,
            'slot' => $slot,
            'patient' => $this->makePatient(),
        ];
    }

    /**
     * @param  array<string, string>  $context
     */
    private function actingAsPatient(array &$context): void
    {
        $userId = $this->makeUser();
        DB::table('patients')->where('id', $context['patient'])->update(['user_id' => $userId]);

        $user = User::query()->findOrFail($userId);
        $this->withToken((string) $user->createToken('cash-booking-test')->plainTextToken);
    }

    public function test_the_booking_details_carry_the_doctor_and_the_same_picture_the_card_shows(): void
    {
        $context = $this->context();

        // The doctor's face, stored exactly as the doctor card and the profile carry it.
        DB::table('doctor_profiles')->where('id', $context['doctor'])->update(['photo_url' => 'doctors/photo-1.jpg']);

        $this->actingAsPatient($context);

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'doctor-photo-1'],
        )->assertCreated()->json('appointment_id');

        // The screen the app opens from "تفاصيل الحجز".
        $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('appointment.doctor_photo_url', 'doctors/photo-1.jpg')
            ->assertJsonPath('appointment.doctor_avatar_url', 'doctors/photo-1.jpg')
            ->assertJsonStructure(['appointment' => ['doctor_name', 'doctor_specialty']]);

        // The card in the list says the same thing, so both screens draw one shape.
        $this->getJson('/api/v1/me/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.doctor_photo_url', 'doctors/photo-1.jpg');
    }

    public function test_the_visit_carries_the_speciality_the_centre_gave_the_doctor(): void
    {
        $context = $this->context();

        // The centre names the speciality when it adds the doctor; the doctor's own
        // profile column is empty, as it is for every doctor created from that screen.
        $specialtyId = (string) Str::uuid();
        DB::table('specialties')->insert([
            'id' => $specialtyId,
            'provider_id' => $context['provider'],
            'name' => 'تقويم الأسنان',
            'sort_order' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('doctor_affiliations')
            ->where('provider_id', $context['provider'])
            ->where('doctor_profile_id', $context['doctor'])
            ->update(['specialty_id' => $specialtyId]);

        $this->actingAsPatient($context);

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'doctor-specialty-1'],
        )->assertCreated()->json('appointment_id');

        $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('appointment.doctor_specialty', 'تقويم الأسنان');

        $this->getJson('/api/v1/me/appointments')
            ->assertOk()
            ->assertJsonPath('data.0.doctor_specialty', 'تقويم الأسنان');
    }

    public function test_a_machine_reference_never_reaches_the_patient_as_a_reason(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'reason-1'],
        )->assertCreated()->json('appointment_id');

        // A row written the old way: the identifier of the visit that replaced this one,
        // inside the sentence the patient reads.
        DB::table('appointment_status_history')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'appointment_id' => $appointmentId,
            'from_status' => 'confirmed',
            'to_status' => 'rescheduled',
            'reason' => 'rescheduled_to:'.(string) Str::uuid(),
            'actor_role' => 'provider',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        $reason = $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->json('appointment.reschedule_reason');

        $this->assertNull($reason, 'A patient must never be shown an identifier as a reason.');
    }

    public function test_a_reason_a_person_wrote_is_returned_as_written(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'reason-2'],
        )->assertCreated()->json('appointment_id');

        DB::table('appointment_status_history')->insert([
            'id' => (string) Str::uuid(),
            'provider_id' => $context['provider'],
            'appointment_id' => $appointmentId,
            'from_status' => 'confirmed',
            'to_status' => 'rescheduled',
            'reason' => 'الدكتور عنده عملية',
            'actor_role' => 'provider',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);

        $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('appointment.reschedule_reason', 'الدكتور عنده عملية');
    }

    public function test_the_visit_records_the_length_its_slot_was_cut_to(): void
    {
        $context = $this->context();

        // The doctor's own consultation time is the source: 20 minutes, while the
        // service still says 30. The slot the patient picks is 20 minutes long.
        DB::table('doctor_profiles')->where('id', $context['doctor'])->update(['consultation_duration_minutes' => 20]);
        DB::table('appointment_slots')->where('id', $context['slot'])->update([
            'ends_at' => date('Y-m-d H:i:s', strtotime('2027-06-01 09:00:00') + 1200),
        ]);

        $this->actingAsPatient($context);

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'duration-1'],
        )->assertCreated()->json('appointment_id');

        $slotMinutes = (int) DB::table('appointment_slots')
            ->where('id', $context['slot'])
            ->selectRaw('TIMESTAMPDIFF(MINUTE, starts_at, ends_at) AS minutes')
            ->value('minutes');

        $recorded = (int) DB::table('appointments')->where('id', $appointmentId)->value('duration_minutes');

        // The slot is a cell of the doctor's grid; the visit is as long as its service.
        // They agree when the service is cut at the grid's own length, and the visit is
        // longer when the service is: a 30-minute service booked on a 20-minute cell
        // records 30 minutes and covers both cells.
        $serviceMinutes = (int) DB::table('appointment_slots')
            ->join('doctor_service_branches as offerings', function ($join): void {
                $join->on('offerings.id', '=', 'appointment_slots.offering_id')
                    ->on('offerings.provider_id', '=', 'appointment_slots.provider_id');
            })
            ->where('appointment_slots.id', $context['slot'])
            ->value('offerings.duration_minutes');

        $this->assertSame($serviceMinutes, $recorded, 'A visit must be as long as the service it was booked for.');
        $this->assertGreaterThanOrEqual($slotMinutes, $recorded);

        // And the card the patient reads says the same length.
        $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('appointment.duration_minutes', $recorded);
    }

    public function test_the_visit_keeps_the_service_name_it_was_booked_under(): void
    {
        $context = $this->context();
        $this->actingAsPatient($context);

        $before = (string) DB::table('provider_services as s')
            ->join('doctor_service_branches as o', 'o.provider_service_id', '=', 's.id')
            ->where('o.id', $context['offering'])
            ->value('s.name_ar');

        $appointmentId = (string) $this->postJson(
            '/api/v1/appointments',
            ['slot_id' => $context['slot'], 'patient_id' => $context['patient']],
            ['Idempotency-Key' => 'snapshot-1'],
        )->assertCreated()->json('appointment_id');

        // The clinic renames the service after the visit was booked.
        DB::table('provider_services')
            ->whereIn('id', DB::table('doctor_service_branches')->where('id', $context['offering'])->pluck('provider_service_id'))
            ->update(['name_ar' => 'كشف أسنان (الاسم الجديد)']);

        $this->getJson('/api/v1/me/appointments/'.$appointmentId)
            ->assertOk()
            ->assertJsonPath('appointment.service_name', $before);

        $this->assertSame(
            $before,
            (string) DB::table('appointments')->where('id', $appointmentId)->value('service_name_snapshot'),
        );
    }
}
