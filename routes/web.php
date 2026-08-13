<?php

declare(strict_types = 1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\SwitchOrganizationController;
use App\Http\Middleware\EnsureOrganizationSelected;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::prefix('onboarding/organization')->as('onboarding.organization.')->group(function () {
        Route::get('/', [OnboardingController::class, 'create'])->name('create');
        Route::post('/', [OnboardingController::class, 'store'])->name('store');
    });

    Route::prefix('organizations')->as('organizations.')->group(function () {
        Route::post('/', OrganizationController::class)->name('store');
        Route::post('{organization}/switch', SwitchOrganizationController::class)->name('switch');
    });
});

Route::middleware(['auth', 'verified', EnsureOrganizationSelected::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::post('impersonation/{user}', [ImpersonationController::class, 'store'])->name('impersonation.store');
});

Route::middleware(['auth'])->delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
