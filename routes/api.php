<?php

declare(strict_types = 1);

use App\Http\Controllers\Api\ActiveTrackingSessionController;
use App\Http\Controllers\Api\Auth\GoogleExchangeController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\MonitoringSettingsController;
use App\Http\Controllers\Api\OrganizationsController;
use App\Http\Controllers\Api\TasksController;
use App\Http\Controllers\Api\UpsertTrackingSessionController;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', LoginController::class)
    ->middleware('throttle:api-login')
    ->name('api.auth.login');

Route::post('auth/google/exchange', [GoogleExchangeController::class, 'exchange'])
    ->middleware('throttle:google-exchange')
    ->name('api.auth.google.exchange');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', MeController::class)->name('api.auth.me');

    Route::post('auth/logout', LogoutController::class)->name('api.auth.logout');

    Route::middleware('throttle:api')->group(function (): void {
        Route::get('organizations', OrganizationsController::class)
            ->name('api.organizations.index');

        Route::get('organizations/{organization:slug}/tasks', TasksController::class)
            ->missing(fn() => abort(404))
            ->name('api.organizations.tasks.index');

        Route::post('organizations/{organization:slug}/tracking/sessions', UpsertTrackingSessionController::class)
            ->missing(fn() => abort(404))
            ->name('api.organizations.tracking.sessions.upsert');

        Route::get('organizations/{organization:slug}/tracking/sessions/active', ActiveTrackingSessionController::class)
            ->missing(fn() => abort(404))
            ->name('api.organizations.tracking.sessions.active');

        Route::get('organizations/{organization:slug}/monitoring-settings', MonitoringSettingsController::class)
            ->missing(fn() => abort(404))
            ->name('api.organizations.monitoring-settings.show');
    });
});
