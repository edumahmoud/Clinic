<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Every refusal a person has to act on says what to do.
 *
 * The console shows what the API sends. A code with no sentence reached a manager as one
 * generic line, so a real refusal and a broken button looked the same.
 */
final class RefusalSentencesTest extends TestCase
{
    /** @return array<string, string> */
    private function sentences(string $locale): array
    {
        /** @var array<string, string> $sentences */
        $sentences = require base_path('lang/'.$locale.'/refusals.php');

        return $sentences;
    }

    public function test_every_refusal_has_a_sentence_in_both_languages(): void
    {
        $arabic = $this->sentences('ar');
        $english = $this->sentences('en');

        $this->assertNotEmpty($arabic);

        // The same codes in both: a sentence in one language and not the other is a
        // refusal that goes quiet for half the people who see it.
        $this->assertSame(
            array_keys($english),
            array_keys($arabic),
            'the two languages do not name the same refusals',
        );

        foreach ($arabic as $code => $sentence) {
            $this->assertNotSame('', trim($sentence), $code.' has no Arabic sentence');
            $this->assertGreaterThan(10, mb_strlen($sentence), $code.' says too little in Arabic');
        }

        foreach ($english as $code => $sentence) {
            $this->assertNotSame('', trim($sentence), $code.' has no English sentence');
            $this->assertGreaterThan(10, mb_strlen($sentence), $code.' says too little in English');
        }
    }

    public function test_the_codes_the_console_meets_are_all_named(): void
    {
        $arabic = $this->sentences('ar');

        foreach ([
            'last_supervisor',
            'claim_taken',
            'claim_required',
            'booking_capability_required',
            'staff_capability_required',
            'capability_not_held',
            'supervisor_required',
            'self_change',
            'confirmation_already_decided',
            'not_claimed',
            'branch_not_found',
            'phone_taken',
            'email_taken',
            'hours_unavailable',
        ] as $code) {
            $this->assertArrayHasKey($code, $arabic, $code.' has no sentence');
        }
    }
}
