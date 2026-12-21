<?php

declare(strict_types=1);

namespace Tests\Feature;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * The screens draw the centre's data and nothing else.
 *
 * Two demo datasets reached a real centre's workspace before, so the rule is now held by a
 * test rather than by memory: no sample person, no sample date, and no currency glyph
 * written into a screen. Everything the staff reads comes from the API, and the only
 * hardcoded symbol in the interface is the one table that maps a currency code to the way
 * people write it.
 */
final class UiScreensCarryNoDemoDataTest extends TestCase
{
    /** Values that only a sample dataset carries. */
    private const DEMO_MARKERS = [
        'nileclinic',
        'حسام الدين',
        'سارة عبد الرحمن',
        'منى عبد العزيز',
        'كريم فؤاد',
        'TODAY_LABEL',
        '2026-12-21',
    ];

    /**
     * Where the deployment's own name may appear: the doors a person passes before they
     * are inside any centre, and the note that sends a patient to the app.
     *
     * @var list<string>
     */
    private const PLATFORM_NAME_FILES = [
        'app/client.tsx',
        'components/door.tsx',
        'app/api/session/route.ts',
        'app/c/[code]/page.tsx',
        'lib/sign-in-message.ts',
    ];

    /**
     * The glyphs a screen would print if it assumed a currency instead of reading one.
     *
     * @var list<string>
     */
    private const CURRENCY_GLYPHS = ['ج.م', 'ر.س', 'د.إ'];

    public function test_the_sample_dataset_is_gone(): void
    {
        self::assertFileDoesNotExist(base_path('ui/src/lib/data.ts'));
    }

    public function test_no_screen_carries_a_sample_value(): void
    {
        $offences = [];

        foreach ($this->sources() as $relative => $body) {
            foreach (self::DEMO_MARKERS as $marker) {
                if (str_contains($body, $marker)) {
                    $offences[] = $relative.' carries '.$marker;
                }
            }
        }

        self::assertSame([], $offences, 'A sample value is back on the screens: '.implode('; ', $offences));
    }

    public function test_the_deployment_name_stays_on_the_doors(): void
    {
        $offences = [];

        foreach ($this->sources() as $relative => $body) {
            if (in_array($relative, self::PLATFORM_NAME_FILES, true)) {
                continue;
            }

            if (str_contains($body, 'ClinicFlow')) {
                $offences[] = $relative;
            }
        }

        self::assertSame([], $offences, 'The deployment name is drawn inside a centre: '.implode(', ', $offences));
    }

    public function test_a_currency_glyph_is_written_in_one_place_only(): void
    {
        foreach ($this->sources() as $relative => $body) {
            if ($relative === 'lib/currency.js') {
                continue;
            }

            foreach (self::CURRENCY_GLYPHS as $glyph) {
                self::assertStringNotContainsString(
                    $glyph,
                    $body,
                    $relative.' writes a currency glyph instead of reading the centre\'s currency.',
                );
            }
        }
    }

    /**
     * Every interface source file, keyed by its path inside `ui/src`.
     *
     * @return array<string, string>
     */
    private function sources(): array
    {
        $root = base_path('ui/src');
        $sources = [];

        $walker = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($walker as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile()) {
                continue;
            }

            if (! in_array($file->getExtension(), ['ts', 'tsx', 'js'], true)) {
                continue;
            }

            $relative = str_replace($root.DIRECTORY_SEPARATOR, '', $file->getPathname());
            $sources[str_replace(DIRECTORY_SEPARATOR, '/', $relative)] = (string) file_get_contents($file->getPathname());
        }

        return $sources;
    }
}
