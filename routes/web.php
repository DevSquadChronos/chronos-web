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
    Route::get('onboarding/organization', [OnboardingController::class, 'create'])->name('onboarding.organization.create');
    Route::post('onboarding/organization', [OnboardingController::class, 'store'])->name('onboarding.organization.store');

    Route::post('organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::post('organizations/{organization}/switch', [SwitchOrganizationController::class, 'store'])->name('organizations.switch');
});

Route::middleware(['auth', 'verified', EnsureOrganizationSelected::class])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::post('impersonation/{user}', [ImpersonationController::class, 'store'])->name('impersonation.store');
});

Route::middleware(['auth'])->delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
