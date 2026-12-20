<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\AccountSettings;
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

    /**
     * The Egyptian set is a language of its own, chosen in settings, never a second
     * wording of the standard one: it lives in its own directory and it is offered
     * beside فصحى and English.
     */
    public function test_the_egyptian_locale_is_offered_beside_the_standard_one(): void
    {
        $this->assertDirectoryExists(lang_path('ar-EG'));

        $this->assertSame(['ar', 'ar-EG', 'en'], AccountSettings::LOCALES);

        // Nothing invented: every key the dialect carries is a key the standard set has.
        $standard = self::keys((string) file_get_contents(lang_path('ar/app.php')));
        $dialect = self::keys((string) file_get_contents(lang_path('ar-EG/app.php')));

        $this->assertSame([], array_values(array_diff($dialect, $standard)), 'The dialect set carries keys the standard set does not');
    }

    /**
     * Every array key in a language file, at any depth.
     *
     * @return list<string>
     */
    private static function keys(string $source): array
    {
        preg_match_all("/'([a-z0-9_]+)'\\s*=>/", $source, $matches);

        return array_values(array_unique($matches[1]));
    }
}
