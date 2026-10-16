<?php

declare(strict_types = 1);

use App\Http\Controllers\Api\ActiveTrackingSessionController;
use App\Http\Controllers\Api\Auth\GoogleExchangeController;
use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\MonitoringSettingsController;
use App\Http\Controllers\Api\OrganizationsController;
use App\Http\Controllers\Api\PinTaskController;
use App\Http\Controllers\Api\ProjectsController;
use App\Http\Controllers\Api\StoreActivityController;
use App\Http\Controllers\Api\StoreTaskController;
use App\Http\Controllers\Api\StoreUsbDeviceEventController;
use App\Http\Controllers\Api\StoreUsbVolumeFilesController;
use App\Http\Controllers\Api\TasksController;
use App\Http\Controllers\Api\TimeEntriesController;
use App\Http\Controllers\Api\TimeSummaryController;
use App\Http\Controllers\Api\UnpinTaskController;
use App\Http\Controllers\Api\UpdateTimeReportController;
use App\Http\Controllers\Api\UploadScreenshotController;
use App\Http\Controllers\Api\UpsertTrackingSessionController;
use App\Http\Middleware\InitializeTenancyFromRouteOrganization;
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

    Route::middleware('throttle:api')
        ->prefix('organizations')
        ->name('api.organizations.')
        ->group(function (): void {
            Route::get('/', OrganizationsController::class)->name('index');

            Route::middleware(InitializeTenancyFromRouteOrganization::class)->group(function (): void {
                Route::get('{organization:slug}/tasks', TasksController::class)
                    ->missing(fn() => abort(404))
                    ->name('tasks.index');

                Route::post('{organization:slug}/tasks', StoreTaskController::class)
                    ->missing(fn() => abort(404))
                    ->name('tasks.store');

                Route::put('{organization:slug}/tasks/{taskId}/pin', PinTaskController::class)
                    ->whereNumber('taskId')
                    ->missing(fn() => abort(404))
                    ->name('tasks.pin');

                Route::delete('{organization:slug}/tasks/{taskId}/pin', UnpinTaskController::class)
                    ->whereNumber('taskId')
                    ->missing(fn() => abort(404))
                    ->name('tasks.unpin');

                Route::get('{organization:slug}/projects', ProjectsController::class)
                    ->missing(fn() => abort(404))
                    ->name('projects.index');

                Route::get('{organization:slug}/time-summary', TimeSummaryController::class)
                    ->missing(fn() => abort(404))
                    ->name('time-summary.show');

                Route::get('{organization:slug}/time-entries', TimeEntriesController::class)
                    ->missing(fn() => abort(404))
                    ->name('time-entries.index');

                Route::post('{organization:slug}/tracking/sessions', UpsertTrackingSessionController::class)
                    ->missing(fn() => abort(404))
                    ->name('tracking.sessions.upsert');

                Route::get('{organization:slug}/tracking/sessions/active', ActiveTrackingSessionController::class)
                    ->missing(fn() => abort(404))
                    ->name('tracking.sessions.active');

                Route::post('{organization:slug}/tracking/sessions/{clientSessionId}/screenshots', UploadScreenshotController::class)
                    ->missing(fn() => abort(404))
                    ->name('tracking.sessions.screenshots.store');

                Route::post('{organization:slug}/tracking/sessions/{clientSessionId}/activity', StoreActivityController::class)
                    ->missing(fn() => abort(404))
                    ->name('tracking.sessions.activity.store');

                Route::patch('{organization:slug}/tracking/sessions/{clientSessionId}/time', UpdateTimeReportController::class)
                    ->missing(fn() => abort(404))
                    ->name('tracking.sessions.time.update');

                Route::get('{organization:slug}/monitoring-settings', MonitoringSettingsController::class)
                    ->missing(fn() => abort(404))
                    ->name('monitoring-settings.show');

                Route::post('{organization:slug}/usb-device-events', StoreUsbDeviceEventController::class)
                    ->missing(fn() => abort(404))
                    ->name('usb-device-events.store');

                Route::post('{organization:slug}/usb-device-events/{clientEventId}/files', StoreUsbVolumeFilesController::class)
                    ->missing(fn() => abort(404))
                    ->name('usb-device-events.files.store');
            });
        });
});
