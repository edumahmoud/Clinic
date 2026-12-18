<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Support\FeatureGate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every launch gate is closed by default and refuses with 503; switching the flag
 * on lets the request through. No product rule is exercised here — only the
 * boundary.
 */
final class FeatureGateTest extends TestCase
{
    /**
     * The two gates the owner opened on 18 December 2026. They are open by default in
     * config/gates.php, so this list describes the product, not the test environment.
     */
    private const OPEN_IN_THIS_ENVIRONMENT = ['G-05', 'G-06'];

    public function test_every_gate_is_closed_by_default(): void
    {
        $gates = FeatureGate::all();

        $this->assertSame(['G-01', 'G-02', 'G-03', 'G-04', 'G-05', 'G-06', 'G-07'], $gates);

        foreach ($gates as $gate) {
            $this->assertSame(
                in_array($gate, self::OPEN_IN_THIS_ENVIRONMENT, true),
                FeatureGate::enabled($gate),
                $gate.' has the wrong state for this environment'
            );
        }
    }

    public function test_a_closed_gate_refuses_the_request_with_a_reason(): void
    {
        foreach (FeatureGate::all() as $gate) {
            config(['gates.'.$gate.'.enabled' => false]);

            Route::middleware(['gate:'.$gate])->get('/_gates/'.$gate, fn () => response()->json(['ok' => true]));

            $response = $this->getJson('/_gates/'.$gate);

            $response->assertStatus(503);
            $this->assertNotSame('', (string) $response->json('message'));
        }
    }

    public function test_an_open_gate_lets_the_request_through(): void
    {
        config(['gates.G-01.enabled' => true]);

        Route::middleware(['gate:G-01'])->get('/_gates/open', fn () => response()->json(['ok' => true]));

        $this->getJson('/_gates/open')->assertOk()->assertJsonPath('ok', true);
    }

    public function test_an_unknown_gate_is_closed(): void
    {
        Route::middleware(['gate:G-99'])->get('/_gates/unknown', fn () => response()->json(['ok' => true]));

        $this->getJson('/_gates/unknown')->assertStatus(503);
    }
}
