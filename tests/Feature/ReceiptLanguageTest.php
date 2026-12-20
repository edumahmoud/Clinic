<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The receipt is printed for a patient, so it may not carry a raw key.
 *
 * The words lived under a patient-only branch of the language file while the desk and
 * the printed page asked for them at the top level, so the live page showed
 * "app.receipt.title" as the button and the heading.
 */
final class ReceiptLanguageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_receipt_word_exists_in_both_languages(): void
    {
        $keys = [
            'app.receipt.title',
            'app.receipt.number',
            'app.receipt.booking',
            'app.receipt.patient',
            'app.receipt.doctor',
            'app.receipt.service',
            'app.receipt.visit_time',
            'app.receipt.method',
            'app.receipt.amount',
            'app.receipt.paid',
            'app.receipt.refunded',
            'app.receipt.remaining',
            'app.receipt.entry_time',
            'app.receipt.entry_type',
            'app.receipt.collected_by',
            'app.receipt.print',
            'app.receipt.back',
            'app.receipt.printed_by',
        ];

        foreach (['ar', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ($keys as $key) {
                $this->assertNotSame($key, __($key), "Missing {$key} in {$locale}.");
            }
        }
    }
}
