<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Booking\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\TenantFixtures;
use Tests\TestCase;

/**
 * An idempotency key is a promise with a lifetime.
 *
 * While the record is alive the same key replays the same answer. Once it expires the
 * key is free again: the old record must not block a new booking, and housekeeping
 * removes it.
 */
final class IdempotencyLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use TenantFixtures;

    public function test_a_live_key_replays_the_first_result(): void
    {
        $context = $this->context();
        $service = new BookingService;

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-live');
        $second = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-live');

        $this->assertTrue($first->isSuccess());
        $this->assertTrue($second->replayed);
        $this->assertSame($first->appointmentId, $second->appointmentId);
        $this->assertSame(1, DB::table('appointments')->count());
    }

    public function test_an_expired_key_can_be_used_again(): void
    {
        $context = $this->context();
        $service = new BookingService;

        $first = $service->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-expired');
        $this->assertTrue($first->isSuccess());

        // The window closes.
        DB::table('booking_idempotency_records')->update(['expires_at' => now()->subMinute()]);

        $otherSlot = $this->makeSlot($context['provider'], $context['branch'], $context['offering'], 1, '2027-11-11 09:00:00');
        $second = $service->book($context['provider'], $otherSlot, $context['patient'], $context['actor'], 'key-expired');

        // Not a replay: a new booking, and the dead record was replaced rather than
        // blocking the insert on the unique key.
        $this->assertTrue($second->isSuccess());
        $this->assertFalse($second->replayed);
        $this->assertNotSame($first->appointmentId, $second->appointmentId);
        $this->assertSame(2, DB::table('appointments')->count());
        $this->assertSame(1, DB::table('booking_idempotency_records')->count());
        $this->assertSame(
            (string) $second->appointmentId,
            (string) DB::table('booking_idempotency_records')->value('result_reference')
        );
    }

    public function test_the_prune_command_removes_expired_records_only(): void
    {
        $context = $this->context();
        (new BookingService)->book($context['provider'], $context['slot'], $context['patient'], $context['actor'], 'key-old');

        DB::table('booking_idempotency_records')->update(['expires_at' => now()->subDay()]);

        $this->artisan('idempotency:prune')
            ->expectsOutputToContain('Deleted 1 expired idempotency records.')
            ->assertSuccessful();

        $this->assertSame(0, DB::table('booking_idempotency_records')->count());
        $this->assertSame(1, DB::table('appointments')->count());
    }

    /**
     * @return array{provider: string, branch: string, offering: string, slot: string, patient: string, actor: string}
     */
    private function context(): array
    {
        $provider = $this->makeProvider();
        $branch = $this->makeBranch($provider);
        $service = $this->makeService($provider);
        $doctor = $this->makeDoctorProfile();
        $offering = $this->makeOffering($provider, $branch, $doctor, $service);

        return [
            'provider' => $provider,
            'branch' => $branch,
            'offering' => $offering,
            'slot' => $this->makeSlot($provider, $branch, $offering, 1, '2027-11-10 09:00:00'),
            'patient' => $this->makePatient(),
            'actor' => $this->makeUser(),
        ];
    }
}
