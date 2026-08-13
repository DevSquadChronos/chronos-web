<?php

declare(strict_types = 1);

use App\Http\Middleware\EnsureOrganizationMembership;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ImpersonateMiddleware;
use Illuminate\Auth\Middleware\Authorize;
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

        /*
         * HandleInertiaRequests::share() reads the user's current_organization_id
         * from the DB to compute the shared `currentOrganizationId` prop.
         * EnsureOrganizationMembership updates that same column when the visited
         * `{organization}` differs from it. Neither middleware is in Laravel's
         * default priority list, so without this they'd run in registration
         * order (HandleInertiaRequests first) — meaning the very first page
         * rendered after switching organizations would still report the
         * previous organization as current. Force EnsureOrganizationMembership
         * to run first so the DB write lands before Inertia's props are shared.
         */
        $middleware->appendToPriorityList(
            after: Authorize::class,
            append: HandleInertiaRequests::class,
        );

        $middleware->prependToPriorityList(
            before: HandleInertiaRequests::class,
            prepend: EnsureOrganizationMembership::class,
        );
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
