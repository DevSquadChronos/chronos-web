<?php

declare(strict_types = 1);

use App\Http\Controllers\Api\ActiveTrackingSessionController;
use App\Http\Controllers\Api\Auth\GoogleExchangeController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\SigningKeyController;
use App\Http\Controllers\Api\MonitoringSettingsController;
use App\Http\Controllers\Api\OrganizationsController;
use App\Http\Controllers\Api\StoreActivityController;
use App\Http\Controllers\Api\TasksController;
use App\Http\Controllers\Api\TimeEntriesController;
use App\Http\Controllers\Api\TimeSummaryController;
use App\Http\Controllers\Api\UpdateTimeReportController;
use App\Http\Controllers\Api\UploadScreenshotController;
use App\Http\Controllers\Api\UpsertTrackingSessionController;
use App\Http\Middleware\InitializeTenancyFromRouteOrganization;
use App\Http\Middleware\ValidatePayloadSignature;
use Illuminate\Support\Facades\Route;

Route::post('auth/login', LoginController::class)
    ->middleware('throttle:api-login')
    ->name('api.auth.login');

Route::post('auth/google/exchange', [GoogleExchangeController::class, 'exchange'])
    ->middleware('throttle:google-exchange')
    ->name('api.auth.google.exchange');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('auth/me', MeController::class)->name('api.auth.me');

    Route::get('auth/signing-key', SigningKeyController::class)
        ->middleware('throttle:api')
        ->name('api.auth.signing-key');

    Route::post('auth/logout', LogoutController::class)->name('api.auth.logout');

    Route::middleware('throttle:api')
        ->prefix('organizations')
        ->name('api.organizations.')
        ->group(function (): void {
            Route::get('/', OrganizationsController::class)->name('index');

            Route::prefix('{organization:slug}')
                ->middleware(InitializeTenancyFromRouteOrganization::class)
                ->group(function (): void {
                    Route::get('tasks', TasksController::class)
                        ->missing(fn() => abort(404))
                        ->name('tasks.index');

                    Route::get('time-summary', TimeSummaryController::class)
                        ->missing(fn() => abort(404))
                        ->name('time-summary.show');

                    Route::get('time-entries', TimeEntriesController::class)
                        ->missing(fn() => abort(404))
                        ->name('time-entries.index');

                    Route::prefix('tracking/sessions')
                        ->name('tracking.sessions.')
                        ->group(function (): void {
                            Route::get('active', ActiveTrackingSessionController::class)
                                ->missing(fn() => abort(404))
                                ->name('active');

                            Route::middleware(ValidatePayloadSignature::class)->group(function (): void {
                                Route::post('/', UpsertTrackingSessionController::class)
                                    ->missing(fn() => abort(404))
                                    ->name('upsert');

                                Route::post('{clientSessionId}/screenshots', UploadScreenshotController::class)
                                    ->missing(fn() => abort(404))
                                    ->name('screenshots.store');

                                Route::post('{clientSessionId}/activity', StoreActivityController::class)
                                    ->missing(fn() => abort(404))
                                    ->name('activity.store');

                                Route::patch('{clientSessionId}/time', UpdateTimeReportController::class)
                                    ->missing(fn() => abort(404))
                                    ->name('time.update');
                            });
                        });

                    Route::get('monitoring-settings', MonitoringSettingsController::class)
                        ->missing(fn() => abort(404))
                        ->name('monitoring-settings.show');
                });
        });
});
