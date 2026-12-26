<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\BranchProfile;
use PHPUnit\Framework\TestCase;

/**
 * The line a patient reads for a branch.
 *
 * The centre types its address the way it says it, city included, and keeps the city in
 * its own column as well. The card joined the two and printed the city twice.
 */
final class BranchProfileAddressTest extends TestCase
{
    public function test_the_city_is_not_repeated_when_the_line_already_names_it(): void
    {
        $profile = BranchProfile::public((object) [
            'id' => 'b1',
            'code' => 'T',
            'name' => 'مركز طامية',
            'address_line' => 'أعلى محلات باتا، طامية، الفيوم',
            'city' => 'الفيوم',
            'phone' => null,
            'opening_hours' => null,
            'latitude' => null,
            'longitude' => null,
            'timezone' => 'Africa/Cairo',
        ]);

        $this->assertSame('أعلى محلات باتا، طامية، الفيوم', $profile['address']);
        $this->assertSame('الفيوم', $profile['city']);
    }

    public function test_the_city_is_added_when_the_line_does_not_name_it(): void
    {
        $profile = BranchProfile::public((object) [
            'id' => 'b2',
            'code' => 'T',
            'name' => 'مركز طامية',
            'address_line' => 'شارع الجمهورية',
            'city' => 'الفيوم',
            'phone' => null,
            'opening_hours' => null,
            'latitude' => null,
            'longitude' => null,
            'timezone' => 'Africa/Cairo',
        ]);

        $this->assertSame('شارع الجمهورية، الفيوم', $profile['address']);
    }
}
