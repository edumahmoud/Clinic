<?php

declare(strict_types=1);

namespace App\Providers;

use App\Notifications\Sms\LogSmsGateway;
use App\Notifications\Sms\SmsGateway;
use Illuminate\Support\ServiceProvider;

/**
 * Which SMS gateway the application talks to.
 *
 * The binding is configuration, not code: `log` needs no credentials, and a real
 * provider is one class and one line of configuration away.
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SmsGateway::class, static function (): SmsGateway {
            return match ((string) config('notifications.sms.gateway', 'log')) {
                default => new LogSmsGateway(),
            };
        });
    }
}
