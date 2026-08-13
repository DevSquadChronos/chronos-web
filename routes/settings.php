<?php

declare(strict_types = 1);

use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Middleware\EnsureOrganizationSelected;
use App\Http\Middleware\RequirePasswordIfSet;
use Illuminate\Support\Facades\Route;

$settingsProfilePath = 'settings/profile';

Route::middleware(['auth'])->group(function () use ($settingsProfilePath) {
    Route::redirect('settings', '/' . $settingsProfilePath);

    Route::get($settingsProfilePath, [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch($settingsProfilePath, [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () use ($settingsProfilePath) {
    Route::delete($settingsProfilePath, [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePasswordIfSet::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

Route::middleware(['auth', 'verified', EnsureOrganizationSelected::class])->group(function () {
    Route::get('settings/organization', [OrganizationController::class, 'edit'])->name('organization.edit');
    Route::put('settings/organization', [OrganizationController::class, 'update'])->name('organization.update');
});
