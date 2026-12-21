<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Web\LocaleController;
use App\Http\Middleware\SetLocale;
use Tests\TestCase;

/**
 * The Arabic the product shows is فصحى, everywhere and always.
 *
 * The dialect is easy to reach for and hard to notice in a diff, so this test reads the
 * Arabic set itself: a word that belongs to the Egyptian dialect fails the build and names
 * the file and line it sits on. A word is only matched on its own, so the ordinary Arabic
 * words that merely contain those letters (مشترك، مشرف، مشكلة) are left alone.
 */
final class ArabicIsStandardTest extends TestCase
{
    /**
     * Egyptian words that never belong in written Arabic.
     *
     * @var array<int, string>
     */
    private const DIALECT = [
        'مينفعش', 'مفيش', 'مش', 'لازم', 'اللي', 'دي', 'ده', 'دول', 'بتاع', 'بتاعة', 'بتوع',
        'اتعمل', 'اتعملت', 'عايز', 'عايزة', 'عايزين', 'كده', 'كدا', 'بقى', 'بقت', 'دلوقتي',
        'ازاي', 'إزاي', 'ياريت', 'خلاص', 'برضه', 'خلي', 'خليه', 'خليها', 'معلش', 'حاجة',
        'حاجات', 'فين', 'ليه', 'عشان', 'علشان', 'كمان', 'تاني', 'شوف', 'دوس', 'غلط', 'استنى',
        'ابعت', 'رسايل', 'هتوصل', 'بتظهر', 'هيعمل', 'ايه', 'مين', 'أوي', 'بس', 'لسه',
        'النهاردة', 'بكرة', 'امبارح', 'منين', 'إمتى', 'امتى', 'ازاى', 'عاوز', 'هيكون', 'عندك',
        'معاك', 'برضو',
    ];

    public function test_the_arabic_set_carries_no_egyptian_wording(): void
    {
        $pattern = '/(?<![\p{Arabic}])('.implode('|', array_map(
            static fn (string $word): string => preg_quote($word, '/'),
            self::DIALECT,
        )).')(?![\p{Arabic}])/u';

        $offenders = [];

        foreach ((array) glob(lang_path('ar/*.php')) as $file) {
            $lines = (array) file((string) $file);

            foreach ($lines as $number => $line) {
                if (preg_match($pattern, (string) $line, $hit) === 1) {
                    $offenders[] = basename((string) $file).':'.((int) $number + 1).' «'.$hit[1].'»';
                }
            }
        }

        $this->assertSame([], $offenders, 'The Arabic set must be فصحى: '.implode('، ', $offenders));
    }

    public function test_the_egyptian_locale_is_gone_from_the_code(): void
    {
        $this->assertDirectoryDoesNotExist(lang_path('ar-EG'));

        // The two languages the product offers, in the one place that decides it now that
        // the screens live outside this application.
        $this->assertSame(['ar', 'en'], SetLocale::SUPPORTED);
        $this->assertSame(['ar', 'en'], LocaleController::SUPPORTED);
    }
}
