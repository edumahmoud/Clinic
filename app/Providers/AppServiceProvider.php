<?php

declare(strict_types=1);

namespace App\Providers;

use App\Authorization\ProviderAccess;
use App\Membership\Workspace;
use App\Models\User;
use App\Support\DatabaseEngineGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // What a request learns about who may do what, and where they work, is asked
        // once and kept for that request only: the gates, the middleware, the shell and
        // the component all read the same answers instead of running the same queries.
        $this->app->scoped(Workspace::class, static fn (): Workspace => new Workspace);
    }

    public function boot(): void
    {
        // Every URL this application generates is https in production, including the
        // redirect a browser gets for "/". The proxy in front of the app terminates
        // TLS, and a scheme guessed from the forwarded headers is a guess we do not
        // need to make.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        DatabaseEngineGuard::assertMysqlIsTheDefault();

        // Lazy loading and silently discarded attributes hide bugs; fail loudly
        // outside production so they are fixed before they reach it.
        Model::shouldBeStrict(! $this->app->environment('production'));

        // Migrations that drop or truncate tables must never run in production.
        DB::prohibitDestructiveCommands($this->app->environment('production'));

        // Sanctum's config only treats a token as expired once its age passes the
        // expiration; writing expires_at makes the expiry visible on the row itself.
        PersonalAccessToken::creating(function (PersonalAccessToken $token): void {
            if ($token->getAttribute('expires_at') !== null) {
                return;
            }

            $minutes = (int) config('sanctum.expiration', 60 * 24 * 30);

            if ($minutes > 0) {
                $token->setAttribute('expires_at', now()->addMinutes($minutes));
            }
        });

        // A status change is not a hint: the account's tokens are gone the moment it
        // stops being active, however the row was updated.
        User::updated(function (User $user): void {
            if ($user->wasChanged('account_status') && $user->account_status !== 'active') {
                $user->tokens()->delete();
            }
        });

        // One tenant gate, resolved from the database through ProviderAccess.
        Gate::define('provider_access', function (User $user, string $providerId): bool {
            return (new ProviderAccess($user->id))->isMember($providerId);
        });

        // One capability gate, used by the routes that need a named capability.
        Gate::define('provider_capability', function (User $user, string $providerId, string $capability, ?string $branchId = null): bool {
            $access = new ProviderAccess($user->id);

            // A branch-scoped request is checked against that branch: a grant made for
            // one branch never authorises another.
            return $access->hasRole($providerId, 'provider_supervisor', $branchId)
                || $access->hasCapability($providerId, $capability, $branchId);
        });

        // Platform authority is granted to an account, not to a provider membership.
        Gate::define('platform_admin', function (User $user): bool {
            $now = now();

            return DB::table('platform_role_assignments')
                ->where('user_id', $user->id)
                ->where('role', 'platform_admin')
                ->where('status', 'active')
                ->whereNull('revoked_at')
                ->where(function ($query) use ($now): void {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now);
                })
                ->where(function ($query) use ($now): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>', $now);
                })
                ->exists();
        });

        // Reports: a member holding the `reports` capability, the supervisor, or the
        // accountant. The accountant is a reading role: it opens the money and never
        // touches it, so it is named here and nowhere a write is authorised.
        Gate::define('provider_reports', function (User $user, string $providerId): bool {
            $access = new ProviderAccess($user->id);

            return $access->hasRole($providerId, 'provider_supervisor')
                || $access->hasRole($providerId, 'accountant')
                || $access->hasCapability($providerId, 'reports');
        });

        // The clinic's audit trail: the supervisor only. Staff and doctors make the
        // audited changes; reading who changed what belongs to the provider's admin.
        Gate::define('provider_audit', function (User $user, string $providerId): bool {
            return (new ProviderAccess($user->id))->hasRole($providerId, 'provider_supervisor');
        });

        // Staff assignments: the supervisor, or a member the supervisor handed the
        // `staff` capability to (owner decision on Q-09).
        Gate::define('provider_staff', function (User $user, string $providerId): bool {
            $access = new ProviderAccess($user->id);

            return $access->hasRole($providerId, 'provider_supervisor')
                || $access->hasCapability($providerId, 'staff');
        });

        // Credential attempts are limited per client address; the controller
        // adds a tighter per-email limit on top of this.
        // The ceiling comes from configuration so a demo period can raise it and put it
        // back; the key and the counter are unchanged, so the budgets stay per address.
        RateLimiter::for('auth', function (Request $request): Limit {
            return Limit::perMinute(max(1, (int) config('throttles.auth_per_minute', 10)))
                ->by((string) $request->ip());
        });

        // Self-registration is the one credential door that answers whether a number
        // already has an account, so it is bounded tightly per client address: an
        // attacker who wants to sweep a range of numbers pays fifteen minutes per five.
        RateLimiter::for('patient-register', function (Request $request): Limit {
            return Limit::perMinutes(15, max(1, (int) config('throttles.patient_register_per_hour', 5)))
                ->by((string) $request->ip());
        });

        // The wall screen's link: bounded per token and per address, so a token cannot be
        // used to pull a day thousands of times a minute, and one busy address cannot
        // spend another screen's budget. A wall polls a couple of times a minute.
        RateLimiter::for('display', function (Request $request): Limit {
            $token = (string) $request->route('token');

            return Limit::perMinute(30)->by(hash('sha256', $token).'|'.(string) $request->ip());
        });

        // Booking writes are per-user, not per-address: a whole clinic shares one
        // address, and one patient retrying should not throttle the front desk.
        RateLimiter::for('bookings', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(20)->by($user === null ? (string) $request->ip() : (string) $user->getAuthIdentifier());
        });
    }
}
