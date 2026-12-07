<?php

declare(strict_types = 1);

use App\Http\Middleware\EnsureFullPageVisit;
use App\Http\Middleware\EnsureMcpOrganizationToken;
use App\Http\Middleware\EnsureNotImpersonating;
use App\Http\Middleware\EnsureStrictOAuthAuthorization;
use App\Mcp\Servers\ChronosServer;
use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Facades\Mcp;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use Laravel\Passport\Http\Controllers\ApproveAuthorizationController;
use Laravel\Passport\Http\Controllers\AuthorizationController;
use Laravel\Passport\Http\Controllers\DenyAuthorizationController;
use Stancl\Tenancy\Middleware\InitializeTenancyByPath;

Route::middleware('throttle:mcp-oauth')->group(function (): void {
    Mcp::oauthRoutes();
});

Route::prefix('oauth')->as('passport.')->group(function (): void {
    Route::post('token', [AccessTokenController::class, 'issueToken'])->middleware('throttle:mcp-oauth-token')->name('token');

    Route::middleware(['web', 'auth', 'verified', EnsureNotImpersonating::class])->group(function (): void {
        Route::get('authorize', [AuthorizationController::class, 'authorize'])->middleware([EnsureFullPageVisit::class, EnsureStrictOAuthAuthorization::class])->name('authorizations.authorize');
        Route::post('authorize', [ApproveAuthorizationController::class, 'approve'])->name('authorizations.approve');
        Route::delete('authorize', [DenyAuthorizationController::class, 'deny'])->name('authorizations.deny');
    });
});

Route::middleware([
    'api',
    'auth:sanctum,api',
    'throttle:mcp',
    InitializeTenancyByPath::class,
    EnsureMcpOrganizationToken::class,
])->group(function (): void {
    Mcp::web('mcp/{organization}', ChronosServer::class)->name('mcp.chronos');
});
