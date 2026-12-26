<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Notifications\Push\PushMessage;
use PHPUnit\Framework\TestCase;

/**
 * What a patient is told, in the words the notification carries.
 *
 * Two things were missing and both reached a patient: a visit that moved said nothing at
 * all (the push was skipped as `nothing_to_say`), and a doctor was printed without «د.»
 * in every sentence that named one.
 */
final class PushWordsTest extends TestCase
{
    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'appointment_id' => '11111111-1111-1111-1111-111111111111',
            'booking_reference' => 'K-0007',
            'doctor_name' => 'محمود شريف',
            'starts_at' => '2027-01-01 12:00:00',
            'branch_timezone' => 'Africa/Cairo',
        ];
    }

    public function test_a_moved_visit_says_it_moved_and_says_when(): void
    {
        $words = PushMessage::for('appointment.rescheduled', $this->payload());

        $this->assertNotNull($words, 'a reschedule must have something to say');
        // One wording for both directions: a visit moved earlier is not postponed, and
        // «تأجيل» told patients the opposite of what happened.
        $this->assertSame('تم تغيير الموعد', (string) $words['title']);
        $this->assertStringContainsString('د. محمود شريف', (string) $words['body']);
    }

    public function test_a_move_names_the_time_it_came_from(): void
    {
        $payload = $this->payload();
        $payload['previous_starts_at'] = '2027-01-01 15:00:00';

        $words = PushMessage::for('appointment.rescheduled', $payload);

        $this->assertNotNull($words);
        // The new time leads, and the time it moved from follows it on the same line.
        $this->assertStringContainsString('الموعد الجديد', (string) $words['body']);
        $this->assertStringContainsString('كان', (string) $words['body']);
        $this->assertStringContainsString('٣:٠٠ م', (string) $words['body']);
        $this->assertStringContainsString('١٢:٠٠ م', (string) $words['body']);
    }

    public function test_a_doctor_is_a_doctor_in_every_sentence(): void
    {
        foreach (['appointment.booked', 'appointment.cancelled', 'appointment.reminder'] as $event) {
            $words = PushMessage::for($event, $this->payload());

            $this->assertNotNull($words, $event.' has no words');
            $this->assertStringContainsString('د. محمود شريف', (string) $words['body'], $event);
        }
    }
}
