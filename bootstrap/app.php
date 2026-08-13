<?php

declare(strict_types = 1);

use App\Http\Middleware\EnsureOrganizationMembership;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ImpersonateMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([
                'web',
                'auth',
                'verified',
                InitializeTenancyByPath::class,
                EnsureOrganizationMembership::class,
            ])
                ->prefix('{organization}')
                ->group(base_path('routes/tenant.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            ImpersonateMiddleware::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        /*
         * A `{organization}` path segment that matches no Organization is a bad URL,
         * not a server fault. stancl's TenantCouldNotBeIdentifiedException is a plain
         * Exception rather than an HttpException, so without this it would surface as
         * a 500 and be reported to Sentry — and since `{organization}` is an
         * unconstrained wildcard, every bot crawl and stale bookmark would trigger one.
         */
        $exceptions->map(fn(TenantCouldNotBeIdentifiedException $exception) => new NotFoundHttpException(
            'Organization not found.',
            $exception,
        ));

        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*'),
        );
    })->create();
