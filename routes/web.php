<?php

declare(strict_types = 1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/', HomeController::class)->name('home');

    Route::prefix('onboarding/organization')->as('onboarding.organization.')->group(function () {
        Route::get('/', [OnboardingController::class, 'create'])->name('create');
        Route::post('/', [OnboardingController::class, 'store'])->name('store');
    });

    Route::post('organizations', OrganizationController::class)->name('organizations.store');

    Route::post('impersonation/{user}', [ImpersonationController::class, 'store'])->name('impersonation.store');
});

Route::middleware(['auth'])->delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

// Stub: the invitation-acceptance flow is a separate, not-yet-implemented task.
// This route only exists so InvitationController::store can generate a signed
// URL for OrganizationInvitationReceived without a RouteNotFoundException.
Route::middleware(['signed'])->get('invitations/{token}/accept', fn(string $token) => abort(501))->name('invitations.accept');

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
