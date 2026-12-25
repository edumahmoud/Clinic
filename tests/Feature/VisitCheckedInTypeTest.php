<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Notifications\Types\Registry;
use Tests\TestCase;

/**
 * Checking in is a message of its own, defined in the registry rather than in the sender.
 */
final class VisitCheckedInTypeTest extends TestCase
{
    public function test_the_check_in_event_carries_a_type_of_its_own(): void
    {
        $types = (new Registry)->forEvent('appointment.checked_in');

        $this->assertCount(1, $types);
        $this->assertSame('visit.checked_in', $types[0]->key());
        $this->assertSame('visit_checked_in', $types[0]->category());
        $this->assertSame(['in_app', 'push'], $types[0]->channels());
        $this->assertTrue($types[0]->onByDefault());

        $this->assertSame('تم تسجيل وصولك', $types[0]->render([], 'ar')['title']);
        $this->assertSame('You are checked in', $types[0]->render([], 'en')['title']);
    }
}
