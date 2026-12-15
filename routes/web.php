<?php

declare(strict_types = 1);

use App\Http\Controllers\Auth\DesktopAuthorizeController;
use App\Http\Controllers\Docs\LlmsTxtController;
use App\Http\Controllers\Docs\SitemapController;
use App\Http\Controllers\GuestLanguageController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\InvitationAcceptController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\SelfJoinController;
use App\Http\Controllers\Settings\GoogleCalendarOAuthCallbackController;
use App\Http\Controllers\Settings\JiraOAuthCallbackController;
use App\Services\Docs\DocsRegistry;
use App\Services\Docs\DocsRouteRegistrar;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('onboarding/organization')->as('onboarding.organization.')->group(function (): void {
        Route::get('/', [OnboardingController::class, 'create'])->name('create');
        Route::post('/', [OnboardingController::class, 'store'])->name('store');
    });

    Route::get('join', [SelfJoinController::class, 'create'])->name('join.create');
    Route::post('join', [SelfJoinController::class, 'store'])
        ->middleware('throttle:10,1,self-join')
        ->name('join.store');

    Route::post('organizations', OrganizationController::class)->name('organizations.store');

    Route::get('auth/desktop/authorize', DesktopAuthorizeController::class)->name('auth.desktop.authorize');

    Route::get('integrations/jira/callback', JiraOAuthCallbackController::class)
        ->middleware('throttle:10,1,integrations')
        ->name('integrations.jira.oauth.callback');

    Route::get('integrations/google-calendar/callback', GoogleCalendarOAuthCallbackController::class)
        ->middleware('throttle:10,1,integrations')
        ->name('integrations.google-calendar.oauth.callback');
});

Route::get('welcome', LandingController::class)->name('welcome');
Route::put('language', GuestLanguageController::class)
    ->middleware(['guest', 'throttle:20,1'])
    ->name('guest-language.update');

Route::get('invitations/{token}/accept', InvitationAcceptController::class)
    ->middleware('signed')
    ->name('invitations.accept');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('llms.txt', LlmsTxtController::class)->name('llms');

DocsRouteRegistrar::register(app(DocsRegistry::class));

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
