<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Three languages, one screen: the standard Arabic, the Egyptian Arabic the centre
 * actually speaks, and English. Every one of them has to resolve the words it is shown.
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

    public function test_the_egyptian_locale_is_supported_and_renders_right_to_left(): void
    {
        $this->assertContains('ar-EG', SetLocale::SUPPORTED);

        app()->setLocale('ar-EG');

        $html = view('components.layouts.guest', ['slot' => ''])->render();

        $this->assertStringContainsString('dir="rtl"', $html);
    }

    public function test_the_switch_remembers_the_egyptian_choice(): void
    {
        $this->get('/locale/ar-EG')->assertRedirect();

        $this->assertSame('ar-EG', session('locale'));
    }

    public function test_the_egyptian_locale_speaks_differently_on_the_sign_in_screen(): void
    {
        $keys = ['app.auth.pitch', 'app.auth.forgot', 'app.auth.need_account', 'app.sign_in'];

        foreach ($keys as $key) {
            app()->setLocale('ar');
            $standard = __($key);

            app()->setLocale('ar-EG');
            $egyptian = __($key);

            $this->assertNotSame($standard, $egyptian, "{$key} is still the standard Arabic wording.");
        }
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
