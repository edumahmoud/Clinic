<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\DatabaseEngineGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        DatabaseEngineGuard::assertMysqlIsTheDefault();

        // Lazy loading and silently discarded attributes hide bugs; fail loudly
        // outside production so they are fixed before they reach it.
        Model::shouldBeStrict(! $this->app->environment('production'));

        // Migrations that drop or truncate tables must never run in production.
        DB::prohibitDestructiveCommands($this->app->environment('production'));
    }
}
