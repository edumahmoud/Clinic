<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Display;
use PHPUnit\Framework\TestCase;

/**
 * The one place the screens print a number, a date and a range.
 *
 * The screens are Arabic, so a Latin digit in a table is a defect and a "from – to" that
 * RTL reverses is a worse one. These cases pin both.
 */
final class DisplayTest extends TestCase
{
    public function test_digits_become_arabic_indic(): void
    {
        $this->assertSame('٠١٢٣٤٥٦٧٨٩', Display::digits('0123456789'));
        $this->assertSame('BK-١٢٣', Display::digits('BK-123'));
    }

    public function test_money_keeps_two_decimals_in_arabic_digits(): void
    {
        $this->assertSame('٩٠٠٫٠٠', Display::money(90000));
        $this->assertSame('١٢٬٥٠٠٫٥٠', Display::money(1250050));
    }

    public function test_a_date_reads_as_a_month_name(): void
    {
        $this->assertSame('١٩ ديسمبر ٢٠٢٦', Display::date('2026-12-19 09:19:00'));
        $this->assertSame('١ يناير ٢٠٢٧', Display::date('2026-12-31 22:30:00'));
    }

    public function test_a_time_range_keeps_its_reading_order(): void
    {
        $label = Display::timeRange('09:19', '09:49');

        $this->assertStringStartsWith("\u{2066}", $label);
        $this->assertStringEndsWith("\u{2069}", $label);
        $this->assertSame('٠٩:١٩ – ٠٩:٤٩', str_replace(["\u{2066}", "\u{2069}"], '', $label));
    }

    public function test_a_date_range_prints_start_then_end(): void
    {
        $label = Display::dateRange('2026-12-01', '2026-12-19');

        $this->assertSame('١ ديسمبر ٢٠٢٦ – ١٩ ديسمبر ٢٠٢٦', str_replace(["\u{2066}", "\u{2069}"], '', $label));
    }
}
