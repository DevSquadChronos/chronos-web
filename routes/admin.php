<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\UsersController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])
    ->prefix('admin')
    ->name('admin.')
    ->can(Can::AccessAdmin)
    ->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('/users', [UsersController::class, 'index'])->name('users.index');
        Route::patch('/users/{user}', [UsersController::class, 'update'])->name('users.update');
        Route::put('/users/{user}/permissions', [UsersController::class, 'updatePermissions'])->name('users.permissions');

        Route::post('/users/{user}/impersonate', [UsersController::class, 'impersonate'])
            ->name('users.impersonate')
            ->can(Can::Impersonate);
    });

Route::middleware(['auth'])->delete('/admin/impersonation', [UsersController::class, 'stopImpersonation'])->name('admin.impersonation.stop');

// colocar o formatador de blade no livewire
