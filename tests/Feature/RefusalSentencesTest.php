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

    public function test_every_controller_that_catches_a_refusal_answers_with_a_sentence(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Controllers')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $code = (string) file_get_contents($file->getPathname());

            $catches = preg_match('/catch \((MedicalRefused|ScheduleRefused|StaffRefused) \$/', $code) === 1;

            if ($catches && ! str_contains($code, 'use AnswersRefusals;')) {
                $offenders[] = $file->getFilename();
            }
        }

        // A controller that builds its own body sends the code and nothing else, which is
        // how a refusal came to look like a broken button. The trait is the one place that
        // turns a refusal into a response.
        $this->assertSame([], $offenders, 'these answer a refusal without a sentence: '.implode(', ', $offenders));
    }

    public function test_every_clinical_refusal_thrown_has_a_sentence(): void
    {
        $arabic = $this->sentences('ar');
        $english = $this->sentences('en');

        $codes = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all(
                "/MedicalRefused\('([a-z_]+)'/",
                (string) file_get_contents($file->getPathname()),
                $matches,
            );

            foreach ((array) $matches[1] as $code) {
                $codes[$code] = true;
            }
        }

        $this->assertNotEmpty($codes, 'no clinical refusal was found to check');

        // A refusal that is thrown but not named here reaches the doctor as a bare code,
        // so this reads the code itself rather than a list somebody has to remember.
        foreach (array_keys($codes) as $code) {
            $this->assertArrayHasKey($code, $arabic, $code.' is thrown but has no Arabic sentence');
            $this->assertArrayHasKey($code, $english, $code.' is thrown but has no English sentence');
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
