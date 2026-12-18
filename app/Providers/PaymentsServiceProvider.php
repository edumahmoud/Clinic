<?php

declare(strict_types=1);

namespace App\Providers;

use App\Payments\Gateway\PaymentGateway;
use App\Payments\Gateway\PaymobGateway;
use App\Payments\Gateway\TestGateway;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Which gateway moves money.
 *
 * The binding is configuration, and an unknown driver refuses loudly instead of
 * falling back to a driver that would collect nothing.
 */
final class PaymentsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentGateway::class, static function (Application $app): PaymentGateway {
            $driver = (string) config('payments.driver', 'test');

            return match ($driver) {
                'test' => $app->make(TestGateway::class),
                'paymob' => $app->make(PaymobGateway::class),
                default => throw new RuntimeException('Unknown payment driver: '.$driver),
            };
        });
    }
}
