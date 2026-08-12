<?php

declare(strict_types = 1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImpersonationController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::post('impersonation/{user}', [ImpersonationController::class, 'store'])->name('impersonation.store');
});

Route::middleware(['auth'])->delete('impersonation', [ImpersonationController::class, 'destroy'])->name('impersonation.destroy');

require __DIR__ . '/settings.php';

require __DIR__ . '/socialite.php';
