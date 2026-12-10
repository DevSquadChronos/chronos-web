<?php

declare(strict_types = 1);

use App\Http\Controllers\Settings\AvatarController;
use App\Http\Controllers\Settings\EmailNotificationsController;
use App\Http\Controllers\Settings\LanguageController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

$settingsProfilePath = 'settings/profile';
$settingsAvatarPath  = 'settings/avatar';

Route::middleware(['auth'])->group(function () use ($settingsProfilePath, $settingsAvatarPath): void {
    Route::redirect('settings', '/' . $settingsProfilePath);

    Route::get($settingsProfilePath, [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch($settingsProfilePath, [ProfileController::class, 'update'])->name('profile.update');

    Route::post($settingsAvatarPath, [AvatarController::class, 'store'])
        ->middleware('throttle:10,1,settings-profile')
        ->name('profile.avatar.update');
    Route::delete($settingsAvatarPath, [AvatarController::class, 'destroy'])
        ->middleware('throttle:10,1,settings-profile')
        ->name('profile.avatar.destroy');

    Route::patch('settings/email-notifications', [EmailNotificationsController::class, 'update'])
        ->middleware('throttle:30,1,settings-email-notifications')
        ->name('email-notifications.update');
});

Route::middleware(['auth', 'verified'])->group(function () use ($settingsProfilePath): void {
    Route::get('settings/danger-zone', [ProfileController::class, 'dangerZone'])->name('profile.dangerZone');
    Route::delete($settingsProfilePath, [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1,password')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::inertia('settings/language', 'settings/language')->name('language.edit');
    Route::patch('settings/language', [LanguageController::class, 'update'])
        ->middleware('throttle:10,1,settings-profile')
        ->name('language.update');
});
