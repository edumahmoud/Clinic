<?php

declare(strict_types=1);

use App\Http\Middleware\DenyProviderPost;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureBranchManagerBranch;
use App\Http\Middleware\EnsureGate;
use App\Http\Middleware\EnsurePasswordIsFresh;
use App\Http\Middleware\EnsurePhoneIsVerified;
use App\Http\Middleware\EnsureProviderAccess;
use App\Http\Middleware\EnsureProviderAudit;
use App\Http\Middleware\EnsureProviderCapability;
use App\Http\Middleware\EnsureProviderReports;
use App\Http\Middleware\EnsureProviderStaff;
use App\Http\Middleware\FlushPendingDeliveries;
use App\Http\Middleware\OpportunisticSchedule;
use App\Http\Middleware\ResolveCentreSlug;
use App\Http\Middleware\ServerTiming;
use App\Http\Middleware\SetLocale;
use App\Support\TrustedProxies;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // The API is served at /api/v1: the `api` prefix plus the `v1` group inside
        // routes/api.php. Vercel is the one exception, and it says so itself: the
        // platform rewrites /api/v1 to /v1 before the request reaches this application
        // and sets VERCEL in the environment, so there the prefix is already gone.
        api: __DIR__.'/../routes/api.php',
        apiPrefix: env('VERCEL') ? '' : 'api',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Sanctum in both modes: SPA session cookies for the web client and
        // personal access tokens for the Flutter client.
        $middleware->statefulApi();

        // The language the person chose in the session is the language of the page.
        $middleware->web(append: [ResolveCentreSlug::class, SetLocale::class]);

        // How long the request took and how much of it was the database, in the header
        // the browser's network panel already reads.
        $middleware->web(append: [ServerTiming::class]);

        // The outbox is drained by an ordinary request when a message has waited past
        // its grace period; the cron gets the first chance, this is the second.
        $middleware->api(append: [FlushPendingDeliveries::class]);

        // And the schedule itself runs on the console's traffic, after the response:
        // the external clock fires every few hours, and a hold that expires in between
        // should not wait for it. Console requests only, one runner at a time.
        $middleware->api(append: [OpportunisticSchedule::class]);

        // Behind a load balancer the request's scheme and client address only arrive in
        // the forwarded headers, and a cookie that is not marked Secure in production is
        // a cookie a plain-http request can carry. Proxies are named explicitly: trusting
        // every address would let any client claim any scheme. On Vercel the platform is
        // the only way in, so it is trusted by default there - see TrustedProxies.
        $proxies = TrustedProxies::at(env('TRUSTED_PROXIES'), (bool) env('VERCEL'));

        if ($proxies !== []) {
            $middleware->trustProxies(at: $proxies);
        }

        // There is no sign-in page inside this application to send a guest to: it is the
        // API, and the web screens live in the Next app. Left to its default, a request
        // that did not ask for JSON is redirected to a route named `login`, which does not
        // exist here - so the caller read a 500 in place of the 401 it had earned.
        $middleware->redirectGuestsTo(fn () => null);

        // `account.active` is applied right after auth:sanctum on every authenticated
        // route, so the user is resolved before the account is checked.
        $middleware->alias([
            'account.active' => EnsureAccountIsActive::class,
            'phone.verified' => EnsurePhoneIsVerified::class,
            'password.fresh' => EnsurePasswordIsFresh::class,
            'provider.access' => EnsureProviderAccess::class,
            'provider.staff' => EnsureProviderStaff::class,
            // A post that may not reach a route whatever its grants: the branch manager
            // runs one branch, and the catalogue, its prices and the settings are not his.
            'provider.post.deny' => DenyProviderPost::class,
            // A branch manager's schedule write lands in his branch, whatever the path says.
            'provider.branch.scope' => EnsureBranchManagerBranch::class,
            'provider.capability' => EnsureProviderCapability::class,
            'provider.reports' => EnsureProviderReports::class,
            'provider.audit' => EnsureProviderAudit::class,
            'gate' => EnsureGate::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // An API call answers in JSON even when the caller forgot to say so. On Vercel
        // the platform rewrites /api/v1 to /v1 before the request arrives, so the bare
        // `v1` paths are the same API and are answered the same way: a 500 page in
        // place of a 401 is a client that cannot tell what went wrong.
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api', 'api/*', 'v1', 'v1/*') || $request->expectsJson(),
        );

        // A refusal a person has to act on arrives with a sentence, not a bare code.
        // abort(409, 'last_supervisor') throws with the code as its message; the console
        // shows what the API sends, so a code alone reached a manager as one generic
        // line for every failure. The sentences live in lang/{locale}/refusals.php.
        $exceptions->render(function (HttpExceptionInterface $error, Request $request) {
            $isApi = $request->is('api', 'api/*', 'v1', 'v1/*') || $request->expectsJson();

            if (! $isApi) {
                return null;
            }

            $code = $error->getMessage();
            $key = 'refusals.'.$code;
            $sentence = __($key);

            if ($sentence === $key) {
                return null;
            }

            return response()->json(['reason' => $code, 'message' => $sentence], $error->getStatusCode());
        });

        // One short line per failure, so a host that keeps only the end of a log still
        // names the exception: the class, the message, and where it was thrown.
        $exceptions->report(function (Throwable $error): void {
            Log::error('FAIL '.get_class($error).': '.$error->getMessage().' @ '.$error->getFile().':'.$error->getLine());
        });
    })->create();
