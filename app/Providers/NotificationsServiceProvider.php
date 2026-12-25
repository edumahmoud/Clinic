<?php

declare(strict_types=1);

namespace App\Providers;

use App\Notifications\Push\FcmPushSender;
use App\Notifications\Push\PushSender;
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
                default => new LogSmsGateway,
            };
        });

        // Firebase is the only push provider today. A test binds its own sender, so the
        // channel is proven without a network call.
        $this->app->bind(PushSender::class, static fn (): PushSender => app(FcmPushSender::class));
    }
}
