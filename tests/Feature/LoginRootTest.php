<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The sign-in form has to be inside the Livewire component, not beside it.
 *
 * Livewire puts the component on the first root node of the view. A style block or any
 * other element above the wrapper becomes the component, the form lands outside it, and
 * the page quietly falls back to a plain browser submit: the fields post nowhere, the
 * screen reloads empty, and no request ever reaches the server. It looks like a
 * server-side refusal and it is not one.
 */
final class LoginRootTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_component_is_the_screen_and_the_form_is_inside_it(): void
    {
        $html = Livewire::test(Login::class)->html();

        $this->assertStringNotContainsString(
            '<style wire:',
            $html,
            'The component landed on a style block instead of the screen wrapper.',
        );

        // The rendered markup is Livewire's own wrapper, so the guard reads the view
        // itself: nothing may sit above the screen wrapper, because Livewire would make
        // that element the component and leave the form outside it.
        $source = (string) file_get_contents(resource_path('views/livewire/login.blade.php'));
        $wrapper = strpos($source, '<div class="signin"');

        $this->assertNotFalse($wrapper, 'The sign-in wrapper is missing from the view.');
        $this->assertStringNotContainsString(
            '<style',
            substr($source, 0, (int) $wrapper),
            'A style block above the wrapper would become the component root.',
        );
    }
}
