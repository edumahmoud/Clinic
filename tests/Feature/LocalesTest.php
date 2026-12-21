<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Web\LocaleController;
use App\Http\Middleware\SetLocale;
use App\Livewire\AccountSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Three languages, one switch: standard Arabic, Egyptian Arabic and English.
 *
 * The dialect is its own set, chosen by the person reading, never a second wording of
 * the standard one: `ArabicIsStandardTest` keeps the standard set written, and this file
 * keeps the three of them offered wherever the language is chosen.
 */
final class LocalesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_supported_locale_resolves_the_screen_words(): void
    {
        $keys = ['app.name', 'app.sign_in', 'app.email', 'app.password', 'app.notifications.title', 'app.offers.title'];

        foreach (['ar', 'ar-EG', 'en'] as $locale) {
            app()->setLocale($locale);

            foreach ($keys as $key) {
                $this->assertNotSame($key, __($key), "Missing {$key} in {$locale}.");
            }
        }
    }

    public function test_the_three_languages_are_the_ones_the_switch_offers(): void
    {
        $this->assertSame(['ar', 'ar-EG', 'en'], SetLocale::SUPPORTED);
        $this->assertSame(['ar', 'ar-EG', 'en'], LocaleController::SUPPORTED);
        $this->assertSame(['ar', 'ar-EG', 'en'], AccountSettings::LOCALES);
    }

    public function test_the_dialect_is_offered_and_reads_right_to_left(): void
    {
        app()->setLocale('ar-EG');

        $html = view('components.layouts.guest', ['slot' => ''])->render();

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertNotSame('app.sign_in', __('app.sign_in'));
    }

    public function test_the_arabic_screens_read_right_to_left(): void
    {
        app()->setLocale('ar');

        $html = view('components.layouts.guest', ['slot' => ''])->render();

        $this->assertStringContainsString('dir="rtl"', $html);
    }

    public function test_the_english_screens_read_left_to_right(): void
    {
        app()->setLocale('en');

        $html = view('components.layouts.guest', ['slot' => ''])->render();

        $this->assertStringContainsString('dir="ltr"', $html);
    }

    public function test_the_switch_remembers_the_choice_and_refuses_a_language_it_does_not_have(): void
    {
        $this->get('/locale/en')->assertRedirect();

        $this->assertSame('en', session('locale'));

        $this->get('/locale/ar-EG')->assertRedirect();

        $this->assertSame('ar-EG', session('locale'));

        $this->get('/locale/fr')->assertNotFound();
    }

    public function test_every_locale_carries_the_same_keys(): void
    {
        /**
         * @param  array<array-key, mixed>  $items
         * @return array<int, string>
         */
        $flatten = static function (array $items, string $prefix = '') use (&$flatten): array {
            $keys = [];

            foreach ($items as $key => $value) {
                $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;

                if (is_array($value)) {
                    $keys = [...$keys, ...$flatten($value, $path)];

                    continue;
                }

                $keys[] = $path;
            }

            return $keys;
        };

        /** @var array<string, mixed> $arabic */
        $arabic = require lang_path('ar/app.php');
        $base = $flatten($arabic);
        sort($base);

        foreach (['ar-EG', 'en'] as $locale) {
            /** @var array<string, mixed> $items */
            $items = require lang_path($locale.'/app.php');
            $keys = $flatten($items);
            sort($keys);

            $this->assertSame([], array_values(array_diff($base, $keys)), $locale.' is missing app translation keys.');
            $this->assertSame([], array_values(array_diff($keys, $base)), $locale.' has app translation keys the Arabic file lacks.');
        }
    }
}
