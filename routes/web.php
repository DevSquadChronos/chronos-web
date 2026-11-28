<?php

declare(strict_types = 1);

use App\Http\Controllers\Auth\DesktopAuthorizeController;
use App\Http\Controllers\Docs\ApiDocsIndexController;
use App\Http\Controllers\Docs\ApiDocsMarkdownController;
use App\Http\Controllers\Docs\ApiDocsPageController;
use App\Http\Controllers\Docs\LlmsTxtController;
use App\Http\Controllers\Docs\SitemapController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationAcceptController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\SelfJoinController;
use App\Http\Controllers\Settings\GoogleCalendarOAuthCallbackController;
use App\Http\Controllers\Settings\JiraOAuthCallbackController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('onboarding/organization')->as('onboarding.organization.')->group(function () {
        Route::get('/', [OnboardingController::class, 'create'])->name('create');
        Route::post('/', [OnboardingController::class, 'store'])->name('store');
    });

    Route::get('join', [SelfJoinController::class, 'create'])->name('join.create');
    Route::post('join', [SelfJoinController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('join.store');

    Route::post('organizations', OrganizationController::class)->name('organizations.store');

    Route::get('auth/desktop/authorize', DesktopAuthorizeController::class)->name('auth.desktop.authorize');

    Route::post('impersonation/{user}', [ImpersonationController::class, 'store'])->name('impersonation.store');

    Route::get('integrations/jira/callback', JiraOAuthCallbackController::class)
        ->middleware('throttle:10,1')
        ->name('integrations.jira.oauth.callback');

    Route::get('integrations/google-calendar/callback', GoogleCalendarOAuthCallbackController::class)
        ->middleware('throttle:10,1')
        ->name('integrations.google-calendar.oauth.callback');
});

Route::middleware(['auth'])->delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

Route::get('invitations/{token}/accept', InvitationAcceptController::class)
    ->middleware('signed')
    ->name('invitations.accept');

Route::get('sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('llms.txt', LlmsTxtController::class)->name('llms');

Route::prefix('docs/api')->as('docs.api.')->group(function () {
    Route::get('/', ApiDocsIndexController::class)->name('index');
    Route::get('{page}.md', ApiDocsMarkdownController::class)->where('page', '[a-z0-9-]+')->name('markdown');
    Route::get('{page}', ApiDocsPageController::class)->where('page', '[a-z0-9-]+')->name('show');
});

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
