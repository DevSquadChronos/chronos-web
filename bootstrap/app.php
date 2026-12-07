<?php

declare(strict_types = 1);

use App\Exceptions\Handlers\RenderErrorPage;
use App\Http\Middleware\EnsureOrganizationMembership;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\ImpersonateMiddleware;
use App\Http\Middleware\RequirePasswordWhenSet;
use App\Http\Middleware\SetLocale;
use App\Support\OAuthConsentPage;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Passport\Exceptions\InvalidAuthTokenException;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use League\OAuth2\Server\Exception\OAuthServerException;
use Sentry\Laravel\Integration;
use Stancl\Tenancy\Contracts\TenantCouldNotBeIdentifiedException;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            Broadcast::routes(['middleware' => ['web', 'auth', 'throttle:api']]);

            Route::middleware([
                'web',
                'auth',
                'verified',
                InitializeTenancyByPath::class,
                EnsureOrganizationMembership::class,
                EnsureTwoFactorEnabled::class,
            ])
                ->prefix('{organization}')
                ->group(base_path('routes/tenant.php'));
        },
    )
    ->withBroadcasting(__DIR__ . '/../routes/channels.php', [
        'prefix'     => 'api',
        'middleware' => ['auth:sanctum', 'abilities:*', 'throttle:api'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', SetLocale::COOKIE]);

        $middleware->alias([
            'abilities'        => CheckAbilities::class,
            'password.confirm' => RequirePasswordWhenSet::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            ImpersonateMiddleware::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->appendToPriorityList(
            after: Authorize::class,
            append: HandleInertiaRequests::class,
        );

        $middleware->prependToPriorityList(
            before: HandleInertiaRequests::class,
            prepend: EnsureOrganizationMembership::class,
        );

        $middleware->appendToPriorityList(
            after: EnsureOrganizationMembership::class,
            append: EnsureTwoFactorEnabled::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        Integration::handles($exceptions);

        $exceptions->dontReport(OAuthServerException::class);

        $exceptions->map(fn(TenantCouldNotBeIdentifiedException $exception) => new NotFoundHttpException(
            'Organization not found.',
            $exception,
        ));

        $exceptions->render(fn(NotFoundHttpException $exception, Request $request) => $request->is('api/*', 'mcp/*') && $exception->getPrevious() instanceof ModelNotFoundException
            ? response()->json(['message' => ''], 404)
            : null);

        $exceptions->render(fn(AccessDeniedHttpException $exception, Request $request) => $exception->getPrevious() instanceof InvalidAuthTokenException
            ? OAuthConsentPage::error($request, 'expired', 403)
            : null);

        Inertia::handleExceptionsUsing(new RenderErrorPage());

        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) => $request->is('api/*', 'mcp/*', 'oauth/token', 'oauth/register', '.well-known/*'),
        );
    })->create();
