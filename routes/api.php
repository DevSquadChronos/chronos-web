<?php

declare(strict_types = 1);

use App\Http\Controllers\Api\ActiveTrackingSessionController;
use App\Http\Controllers\Api\Auth\DesktopTokenController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\Auth\ShowPreferencesController;
use App\Http\Controllers\Api\Auth\SigningKeyController;
use App\Http\Controllers\Api\Auth\UpdateLanguageController;
use App\Http\Controllers\Api\Auth\UpdatePreferencesController;
use App\Http\Controllers\Api\CalendarEventsController;
use App\Http\Controllers\Api\ClaimTimerCommandController;
use App\Http\Controllers\Api\CompleteTimerCommandController;
use App\Http\Controllers\Api\DestroyTimeboxController;
use App\Http\Controllers\Api\External\Activity\EditTimeController as ExternalEditTimeController;
use App\Http\Controllers\Api\External\Activity\PtoController as ExternalPtoController;
use App\Http\Controllers\Api\External\Activity\WorklogController as ExternalWorklogController;
use App\Http\Controllers\Api\External\OrganizationController as ExternalOrganizationController;
use App\Http\Controllers\Api\External\Projects\Members\DestroyProjectMemberController as ExternalDestroyProjectMemberController;
use App\Http\Controllers\Api\External\Projects\Members\ProjectMembersController as ExternalProjectMembersController;
use App\Http\Controllers\Api\External\Projects\Members\StoreProjectMembersController as ExternalStoreProjectMembersController;
use App\Http\Controllers\Api\External\Projects\ProjectsController as ExternalProjectsController;
use App\Http\Controllers\Api\External\Projects\StoreProjectController as ExternalStoreProjectController;
use App\Http\Controllers\Api\External\StatsController as ExternalStatsController;
use App\Http\Controllers\Api\External\TasksController as ExternalTasksController;
use App\Http\Controllers\Api\External\TimeEntriesController as ExternalTimeEntriesController;
use App\Http\Controllers\Api\External\UsersController as ExternalUsersController;
use App\Http\Controllers\Api\MonitoringSettingsController;
use App\Http\Controllers\Api\OrganizationsController;
use App\Http\Controllers\Api\PendingTimerCommandsController;
use App\Http\Controllers\Api\PinTaskController;
use App\Http\Controllers\Api\ProjectsController;
use App\Http\Controllers\Api\RecordTimeboxNotificationController;
use App\Http\Controllers\Api\ShowMemberTimezoneController;
use App\Http\Controllers\Api\StoreActivityController;
use App\Http\Controllers\Api\StoreAppUsageController;
use App\Http\Controllers\Api\StoreCalendarEventTaskController;
use App\Http\Controllers\Api\StoreGitRemoteEventController;
use App\Http\Controllers\Api\StoreSuspiciousActivityEventController;
use App\Http\Controllers\Api\StoreTaskController;
use App\Http\Controllers\Api\StoreTimeboxController;
use App\Http\Controllers\Api\StoreUsbDeviceEventController;
use App\Http\Controllers\Api\StoreUsbVolumeFilesController;
use App\Http\Controllers\Api\TargetHoursDailyGoalController;
use App\Http\Controllers\Api\TasksController;
use App\Http\Controllers\Api\TimeEntriesController;
use App\Http\Controllers\Api\TimeSummaryController;
use App\Http\Controllers\Api\UnpinTaskController;
use App\Http\Controllers\Api\UpdateDeviceController;
use App\Http\Controllers\Api\UpdateMemberTimezoneController;
use App\Http\Controllers\Api\UpdateTimeboxController;
use App\Http\Controllers\Api\UpdateTimeReportController;
use App\Http\Controllers\Api\UploadScreenshotController;
use App\Http\Controllers\Api\UpsertTrackingSessionController;
use App\Http\Middleware\AuthenticateExternalApiKey;
use App\Http\Middleware\EnsureDesktopAppVersion;
use App\Http\Middleware\InitializeTenancyFromRouteOrganization;
use App\Http\Middleware\ValidatePayloadSignature;
use Illuminate\Support\Facades\Route;

Route::post('auth/desktop/token', DesktopTokenController::class)
    ->middleware(['throttle:desktop-token', EnsureDesktopAppVersion::class])
    ->name('api.auth.desktop.token');

Route::middleware(['auth:sanctum', 'abilities:*', EnsureDesktopAppVersion::class])->group(function (): void {
    Route::get('auth/me', MeController::class)->name('api.auth.me');

    Route::get('auth/signing-key', SigningKeyController::class)
        ->middleware('throttle:api')
        ->name('api.auth.signing-key');

    Route::middleware('throttle:api')->group(function (): void {
        Route::get('auth/preferences', ShowPreferencesController::class)
            ->name('api.auth.preferences.show');

        Route::patch('auth/preferences', UpdatePreferencesController::class)
            ->name('api.auth.preferences.update');
    });

    Route::put('auth/language', UpdateLanguageController::class)
        ->middleware('throttle:api')
        ->name('api.auth.language.update');

    Route::post('auth/logout', LogoutController::class)->name('api.auth.logout');

    Route::get('calendar/events', CalendarEventsController::class)
        ->middleware('throttle:tracker-read')
        ->name('api.calendar.events.index');

    Route::prefix('organizations')
        ->name('api.organizations.')
        ->group(function (): void {
            Route::get('/', OrganizationsController::class)
                ->middleware('throttle:tracker-read')
                ->name('index');

            Route::prefix('{organization:slug}')
                ->middleware(InitializeTenancyFromRouteOrganization::class)
                ->group(function (): void {
                    Route::middleware('throttle:tracker-read')->group(function (): void {
                        Route::get('tasks', TasksController::class)
                            ->name('tasks.index');

                        Route::get('projects', ProjectsController::class)
                            ->name('projects.index');

                        Route::get('time-summary', TimeSummaryController::class)
                            ->name('time-summary.show');

                        Route::get('time-entries', TimeEntriesController::class)
                            ->name('time-entries.index');

                        Route::get('tracking/sessions/active', ActiveTrackingSessionController::class)
                            ->name('tracking.sessions.active');

                        Route::get('tracking/commands', PendingTimerCommandsController::class)
                            ->name('tracking.commands.index');

                        Route::get('monitoring-settings', MonitoringSettingsController::class)
                            ->name('monitoring-settings.show');

                        Route::get('timezone', ShowMemberTimezoneController::class)
                            ->name('timezone.show');

                        Route::get('target-hours/daily-goal', TargetHoursDailyGoalController::class)
                            ->name('target-hours.daily-goal.show');
                    });

                    Route::put('timezone', UpdateMemberTimezoneController::class)
                        ->middleware('throttle:api')
                        ->name('timezone.update');

                    Route::middleware('throttle:tracker-sync')->group(function (): void {
                        Route::post('tasks', StoreTaskController::class)
                            ->name('tasks.store');

                        Route::put('tasks/{taskId}/pin', PinTaskController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.pin');

                        Route::delete('tasks/{taskId}/pin', UnpinTaskController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.unpin');

                        Route::post('calendar/events/{eventId}/task', StoreCalendarEventTaskController::class)
                            ->where('eventId', '[A-Za-z0-9_-]{1,1024}')
                            ->name('calendar.events.task.store');

                        Route::post('tasks/{taskId}/timebox', StoreTimeboxController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.timebox.store');

                        Route::patch('tasks/{taskId}/timebox', UpdateTimeboxController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.timebox.update');

                        Route::delete('tasks/{taskId}/timebox', DestroyTimeboxController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.timebox.destroy');

                        Route::post('tasks/{taskId}/timebox/notifications', RecordTimeboxNotificationController::class)
                            ->whereNumber('taskId')
                            ->name('tasks.timebox.notifications.store');

                        Route::prefix('tracking/sessions')
                            ->name('tracking.sessions.')
                            ->middleware(ValidatePayloadSignature::class)
                            ->group(function (): void {
                                Route::post('/', UpsertTrackingSessionController::class)
                                    ->name('upsert');

                                Route::post('{clientSessionId}/screenshots', UploadScreenshotController::class)
                                    ->name('screenshots.store');

                                Route::post('{clientSessionId}/activity', StoreActivityController::class)
                                    ->name('activity.store');

                                Route::post('{clientSessionId}/app-usage', StoreAppUsageController::class)
                                    ->name('app-usage.store');

                                Route::patch('{clientSessionId}/time', UpdateTimeReportController::class)
                                    ->name('time.update');
                            });

                        Route::post('tracking/commands/{commandId}/claim', ClaimTimerCommandController::class)
                            ->whereNumber('commandId')
                            ->name('tracking.commands.claim');

                        Route::post('tracking/commands/{commandId}/complete', CompleteTimerCommandController::class)
                            ->whereNumber('commandId')
                            ->name('tracking.commands.complete');

                        Route::put('device', UpdateDeviceController::class)
                            ->name('device.update');

                        Route::post('usb-device-events', StoreUsbDeviceEventController::class)
                            ->name('usb-device-events.store');

                        Route::post('usb-device-events/{clientEventId}/files', StoreUsbVolumeFilesController::class)
                            ->name('usb-device-events.files.store');

                        Route::post('git-remote-events', StoreGitRemoteEventController::class)
                            ->name('git-remote-events.store');

                        Route::post('suspicious-activity-events', StoreSuspiciousActivityEventController::class)
                            ->name('suspicious-activity-events.store');
                    });
                });
        });
});

Route::prefix('external')
    ->name('api.external.')
    ->middleware(['throttle:external-api', AuthenticateExternalApiKey::class])
    ->group(function (): void {
        Route::get('organization', ExternalOrganizationController::class)->name('organization.show');
        Route::get('users', ExternalUsersController::class)->name('users.index');
        Route::prefix('projects')->name('projects.')->group(function (): void {
            Route::get('/', ExternalProjectsController::class)->name('index');
            Route::post('/', ExternalStoreProjectController::class)->name('store');

            Route::prefix('{projectId}/members')->whereNumber('projectId')->name('members.')->group(function (): void {
                Route::get('/', ExternalProjectMembersController::class)->name('index');
                Route::post('/', ExternalStoreProjectMembersController::class)->name('store');
                Route::delete('{userId}', ExternalDestroyProjectMemberController::class)->whereNumber('userId')->name('destroy');
            });
        });
        Route::get('tasks', ExternalTasksController::class)->name('tasks.index');
        Route::get('time-entries', ExternalTimeEntriesController::class)->name('time-entries.index');
        Route::get('activity/worklog', ExternalWorklogController::class)->name('activity.worklog');
        Route::post('activity/edit-time', ExternalEditTimeController::class)->name('activity.edit-time');
        Route::post('activity/pto', ExternalPtoController::class)->name('activity.pto');
        Route::get('stats/total', ExternalStatsController::class)->name('stats.total');
    });
