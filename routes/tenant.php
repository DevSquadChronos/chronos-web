<?php

declare(strict_types = 1);

use App\Enums\SuspiciousActivityPattern;
use App\Http\Controllers\AlertsController;
use App\Http\Controllers\AlertSummaryController;
use App\Http\Controllers\AllowedDomainsController;
use App\Http\Controllers\CompanyDashboardAgentCoverageDevicesController;
use App\Http\Controllers\CompanyDashboardController;
use App\Http\Controllers\CompanyDashboardExternalDeviceUsersController;
use App\Http\Controllers\CompanyDashboardManualTimeUsersController;
use App\Http\Controllers\CompanyDashboardOverworkUsersController;
use App\Http\Controllers\CompanyDashboardSuspiciousActivityUsersController;
use App\Http\Controllers\EditTimeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\JiraStartLinkController;
use App\Http\Controllers\MemberReportsToController;
use App\Http\Controllers\MemberRoleController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\ProjectJiraSyncController;
use App\Http\Controllers\ProjectMembersController;
use App\Http\Controllers\ProjectsController;
use App\Http\Controllers\ProjectTasksController;
use App\Http\Controllers\ReportsActivityBaselineExportController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\ReportsHoursByProjectController;
use App\Http\Controllers\ReportsManualTimeExportController;
use App\Http\Controllers\ScreencastsController;
use App\Http\Controllers\SecurityEventsController;
use App\Http\Controllers\Settings\ExternalApiIntegrationController;
use App\Http\Controllers\Settings\FeaturesController;
use App\Http\Controllers\Settings\GoogleCalendarIntegrationController;
use App\Http\Controllers\Settings\IntegrationsController;
use App\Http\Controllers\Settings\JiraIntegrationController;
use App\Http\Controllers\Settings\McpIntegrationController;
use App\Http\Controllers\Settings\MonitoringController;
use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Controllers\Settings\OrganizationCreationController;
use App\Http\Controllers\Settings\OrganizationOwnershipController;
use App\Http\Controllers\Settings\OrganizationPtoRequestsController;
use App\Http\Controllers\Settings\OrganizationTimezoneController;
use App\Http\Controllers\Settings\OrganizationTwoFactorController;
use App\Http\Controllers\Settings\RolesController;
use App\Http\Controllers\Settings\TargetHoursController;
use App\Http\Controllers\Settings\TimeDoctorImportController;
use App\Http\Controllers\Settings\TimeDoctorIntegrationController;
use App\Http\Controllers\Settings\WorkHoursController;
use App\Http\Controllers\TaskTemplatesController;
use App\Http\Controllers\TeamDashboardController;
use App\Http\Controllers\TimeOffApprovalsController;
use App\Http\Controllers\TimeOffController;
use App\Http\Controllers\UserDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('jira/start/{key}', JiraStartLinkController::class)
    ->middleware('throttle:30,1,jira-start')
    ->name('jira.start-link');

Route::prefix('dashboard')->as('dashboard.')->group(function (): void {
    Route::get('/', [UserDashboardController::class, 'index'])->name('index');
    Route::get('/team', [TeamDashboardController::class, 'index'])->name('team');
    Route::get('/team/export', [TeamDashboardController::class, 'export'])->middleware('throttle:10,1,exports')->name('team.export');
    Route::get('/company', [CompanyDashboardController::class, 'index'])->name('company');
    Route::get('/company/overwork/{signal}/users', CompanyDashboardOverworkUsersController::class)->name('company.overwork.users');
    Route::get('/company/manual-time/users', CompanyDashboardManualTimeUsersController::class)->name('company.manual-time.users');
    Route::get('/company/external-devices/users', CompanyDashboardExternalDeviceUsersController::class)->name('company.external-devices.users');
    Route::get('/company/suspicious-activity/{pattern}/users', CompanyDashboardSuspiciousActivityUsersController::class)
        ->whereIn('pattern', [SuspiciousActivityPattern::SuspiciousCommand->value, SuspiciousActivityPattern::ArtificialActivity->value])
        ->name('company.suspicious-activity.users');
    Route::get('/company/agent-coverage/devices', CompanyDashboardAgentCoverageDevicesController::class)->name('company.agent-coverage.devices');
    Route::get('/export', [UserDashboardController::class, 'export'])->middleware('throttle:10,1,exports')->name('export');
});

Route::prefix('reports')->as('reports.')->group(function (): void {
    Route::get('/', [ReportsController::class, 'index'])->name('index');
    Route::get('/estimates/export', [ReportsController::class, 'exportEstimates'])->middleware('throttle:10,1,exports')->name('estimates.export');
    Route::post('/estimates/export', [ReportsController::class, 'queueEstimatesExport'])->middleware('throttle:10,1,exports')->name('estimates.export.queue');
    Route::get('/estimates/exports/{export}', [ReportsController::class, 'downloadEstimatesExport'])->whereUuid('export')->middleware('throttle:30,1,exports-downloads')->name('estimates.download');
    Route::get('/activity-baseline/export', [ReportsActivityBaselineExportController::class, 'baseline'])->middleware('throttle:10,1,exports')->name('activity-baseline.export');
    Route::get('/activity-baseline/flagged-periods/export', [ReportsActivityBaselineExportController::class, 'flaggedPeriods'])->middleware('throttle:10,1,exports')->name('activity-baseline.flagged-periods.export');
    Route::get('/manual-time/summary-export', [ReportsManualTimeExportController::class, 'summary'])->middleware('throttle:10,1,exports')->name('manual-time.summary-export');
    Route::get('/manual-time/log-export', [ReportsManualTimeExportController::class, 'log'])->middleware('throttle:10,1,exports')->name('manual-time.log-export');
    Route::get('/export/{export}', [ReportsController::class, 'export'])->middleware('throttle:10,1,exports')->name('export');
    Route::get('/hours-by-project/export', [ReportsHoursByProjectController::class, 'export'])->middleware('throttle:10,1,exports')->name('hours-by-project.export');
    Route::get('/apps-meetings/export', [ReportsController::class, 'exportMeetings'])->middleware('throttle:10,1,exports')->name('apps-meetings.export');
});

Route::prefix('time')->as('time.')->group(function (): void {
    Route::get('/edit', [EditTimeController::class, 'index'])->name('edit');
    Route::put('/day', [EditTimeController::class, 'updateDay'])->name('day.update');
    Route::put('/timezone', [EditTimeController::class, 'updateTimezone'])->name('timezone.update');
    Route::post('/entries', [EditTimeController::class, 'store'])->name('entries.store');
    Route::put('/entries/{timeEntry}', [EditTimeController::class, 'update'])->name('entries.update');
    Route::delete('/entries/{timeEntry}', [EditTimeController::class, 'destroy'])->name('entries.destroy');
});

Route::prefix('time-off')->as('timeOff.')->group(function (): void {
    Route::get('/', [TimeOffController::class, 'index'])->name('index');
    Route::post('/', [TimeOffController::class, 'store'])->middleware('throttle:30,1,time-off')->name('store');
    Route::get('/approvals', [TimeOffApprovalsController::class, 'index'])->name('approvals.index');
    Route::post('/{ptoRequest}/cancel', [TimeOffController::class, 'cancel'])->name('cancel');
    Route::post('/{ptoRequest}/approve', [TimeOffApprovalsController::class, 'approve'])->name('approve');
    Route::post('/{ptoRequest}/decline', [TimeOffApprovalsController::class, 'decline'])->name('decline');
});

Route::prefix('screencasts')->as('screencasts.')->group(function (): void {
    Route::get('/', [ScreencastsController::class, 'index'])->name('index');
    Route::delete('/', [ScreencastsController::class, 'destroy'])->name('destroy');
    Route::post('/restore', [ScreencastsController::class, 'restore'])->name('restore');
});

Route::prefix('settings')->as('organization.')->group(function (): void {
    Route::get('/general', [OrganizationController::class, 'edit'])->name('edit');
    Route::put('/general', [OrganizationController::class, 'update'])->name('update');
    Route::get('/danger-zone', [OrganizationController::class, 'dangerZone'])->name('dangerZone');
    Route::delete('/danger-zone', [OrganizationController::class, 'destroy'])->name('destroy');
    Route::put('/ownership', [OrganizationOwnershipController::class, 'update'])
        ->middleware('throttle:10,1,org-ownership')
        ->name('ownership.update');
    Route::put('/two-factor', [OrganizationTwoFactorController::class, 'update'])->name('twoFactor.update');
    Route::put('/organization-creation', OrganizationCreationController::class)->name('organizationCreation.update');
    Route::put('/timezone', [OrganizationTimezoneController::class, 'update'])->name('timezone.update');
    Route::put('/pto-requests', [OrganizationPtoRequestsController::class, 'update'])->name('ptoRequests.update');
});

Route::prefix('settings/monitoring')->as('monitoring.')->group(function (): void {
    Route::get('/', [MonitoringController::class, 'edit'])->name('edit');
    Route::put('/', [MonitoringController::class, 'update'])->name('update');
    Route::put('/roles/{role}', [MonitoringController::class, 'updateRole'])->name('roles.update');
    Route::delete('/roles/{role}', [MonitoringController::class, 'destroyRole'])->name('roles.destroy');
    Route::put('/members/{user}', [MonitoringController::class, 'updateMember'])->name('members.update');
    Route::delete('/members/{user}', [MonitoringController::class, 'destroyMember'])->name('members.destroy');
});

Route::prefix('settings/features')->as('features.')->group(function (): void {
    Route::get('/', [FeaturesController::class, 'edit'])->name('edit');
    Route::put('/', [FeaturesController::class, 'update'])->name('update');
});

Route::prefix('settings/work-hours')->as('workHours.')->group(function (): void {
    Route::get('/', [WorkHoursController::class, 'edit'])->name('edit');
    Route::put('/', [WorkHoursController::class, 'update'])->name('update');
    Route::put('/members/{user}', [WorkHoursController::class, 'updateMember'])->name('members.update');
    Route::delete('/members/{user}', [WorkHoursController::class, 'destroyMember'])->name('members.destroy');
});

$monthPattern = '[0-9]{4}-(0[1-9]|1[0-2])';

Route::prefix('settings/target-hours')->as('targetHours.')->group(function () use ($monthPattern): void {
    Route::get('/', [TargetHoursController::class, 'edit'])->name('edit');
    Route::put('/default', [TargetHoursController::class, 'updateDefault'])->name('default.update');
    Route::delete('/default', [TargetHoursController::class, 'destroyDefault'])->name('default.destroy');
    Route::post('/months', [TargetHoursController::class, 'storeMonth'])->name('months.store');
    Route::put('/months/{month}', [TargetHoursController::class, 'updateMonth'])->where('month', $monthPattern)->name('months.update');
    Route::delete('/months/{month}', [TargetHoursController::class, 'destroyMonth'])->where('month', $monthPattern)->name('months.destroy');
    Route::post('/months/{month}/restore', [TargetHoursController::class, 'restoreMonth'])->where('month', $monthPattern)->name('months.restore');
});

Route::prefix('settings/integrations')->as('integrations.')->group(function (): void {
    Route::get('/', [IntegrationsController::class, 'index'])->name('index');
    Route::get('/jira', [JiraIntegrationController::class, 'show'])->name('jira.show');
    Route::delete('/jira', [JiraIntegrationController::class, 'destroy'])->name('jira.destroy');
    Route::post('/jira/connect', [JiraIntegrationController::class, 'connect'])->middleware('throttle:10,1,integrations')->name('jira.connect');
    Route::get('/jira/callback', [JiraIntegrationController::class, 'callback'])->middleware('throttle:10,1,integrations')->name('jira.callback');
    Route::post('/jira/sync', [JiraIntegrationController::class, 'sync'])->middleware('throttle:10,1,integrations')->name('jira.sync');
    Route::put('/jira/projects/{jiraProject}', [JiraIntegrationController::class, 'link'])->middleware('throttle:60,1,integrations-jira-projects')->name('jira.projects.link');
    Route::put('/jira/projects/{jiraProject}/rate', [JiraIntegrationController::class, 'updateRate'])->middleware('throttle:60,1,integrations-jira-projects')->name('jira.projects.rate');
    Route::post('/google-calendar/connect', [GoogleCalendarIntegrationController::class, 'connect'])->middleware('throttle:10,1,integrations')->name('google-calendar.connect');
    Route::delete('/google-calendar', [GoogleCalendarIntegrationController::class, 'destroy'])->middleware('throttle:10,1,integrations')->name('google-calendar.destroy');
    Route::post('/external-api', [ExternalApiIntegrationController::class, 'store'])->middleware('throttle:10,1,api-credentials')->name('external-api.store');
    Route::put('/external-api', [ExternalApiIntegrationController::class, 'update'])->middleware('throttle:10,1,api-credentials')->name('external-api.update');
    Route::delete('/external-api', [ExternalApiIntegrationController::class, 'destroy'])->name('external-api.destroy');
    Route::get('/mcp', [McpIntegrationController::class, 'show'])->name('mcp.show');
    Route::post('/mcp', [McpIntegrationController::class, 'store'])->middleware('throttle:10,1,api-credentials')->name('mcp.store');
    Route::delete('/mcp', [McpIntegrationController::class, 'destroy'])->middleware('throttle:10,1,api-credentials')->name('mcp.destroy');
    Route::delete('/mcp/connections/{client}', [McpIntegrationController::class, 'destroyConnection'])->whereUuid('client')->middleware('throttle:10,1,api-credentials')->name('mcp.connections.destroy');

    Route::prefix('time-doctor')->as('time-doctor.')->group(function (): void {
        Route::get('/', [TimeDoctorIntegrationController::class, 'show'])->name('show');
        Route::post('/connect', [TimeDoctorIntegrationController::class, 'connect'])->name('connect');
        Route::post('/company', [TimeDoctorIntegrationController::class, 'selectCompany'])->name('company');
        Route::delete('/', [TimeDoctorIntegrationController::class, 'destroy'])->name('destroy');
        Route::post('/imports', [TimeDoctorImportController::class, 'store'])->name('imports.store');
    });
});

Route::prefix('roles')->as('roles.')->group(function (): void {
    Route::get('/', [RolesController::class, 'index'])->name('index');
    Route::post('/', [RolesController::class, 'store'])->name('store');
    Route::patch('/{role}', [RolesController::class, 'update'])->name('update');
    Route::patch('/{role}/permissions', [RolesController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/{role}', [RolesController::class, 'destroy'])->name('destroy');
});

Route::prefix('projects')->as('projects.')->group(function (): void {
    Route::get('/', [ProjectsController::class, 'index'])->name('index');
    Route::get('/{project}', [ProjectsController::class, 'show'])->name('show');
    Route::post('/', [ProjectsController::class, 'store'])->name('store');
    Route::put('/{project}', [ProjectsController::class, 'update'])->name('update');
    Route::post('/{project}/archive', [ProjectsController::class, 'archive'])->name('archive');
    Route::post('/{project}/restore', [ProjectsController::class, 'restore'])->name('restore');
    Route::post('/{project}/members', [ProjectMembersController::class, 'store'])->name('members.store');
    Route::delete('/{project}/members/{user}', [ProjectMembersController::class, 'destroy'])->name('members.destroy');
    Route::post('/{project}/jira/sync', ProjectJiraSyncController::class)->middleware('throttle:10,1,projects-jira-sync')->name('jira.sync');
    Route::post('/{project}/tasks', [ProjectTasksController::class, 'store'])->name('tasks.store');
    Route::post('/{project}/tasks/from-template', [ProjectTasksController::class, 'storeFromTemplate'])->name('tasks.storeFromTemplate');
    Route::put('/{project}/tasks/{task}', [ProjectTasksController::class, 'update'])->name('tasks.update');
    Route::delete('/{project}/tasks/{task}', [ProjectTasksController::class, 'destroy'])->name('tasks.destroy');
});

Route::prefix('invitations')->as('invitations.')->group(function (): void {
    Route::post('/', [InvitationController::class, 'store'])->name('store');
    Route::post('/{invitation}/resend', [InvitationController::class, 'resend'])->name('resend');
    Route::delete('/{invitation}', [InvitationController::class, 'destroy'])->name('destroy');
});

Route::prefix('members')->as('members.')->group(function (): void {
    Route::get('/', [MembersController::class, 'index'])->name('index');
    Route::get('/{user}', [MembersController::class, 'show'])->name('show');
    Route::patch('/{user}/role', [MemberRoleController::class, 'update'])->name('role.update');
    Route::patch('/{user}/reports-to', [MemberReportsToController::class, 'update'])->name('reports-to.update');
    Route::post('/{user}/deactivate', [MembersController::class, 'deactivate'])->name('deactivate');
    Route::post('/{user}/reactivate', [MembersController::class, 'reactivate'])->name('reactivate');
});

Route::prefix('allowed-domains')->as('allowed-domains.')->group(function (): void {
    Route::post('/', [AllowedDomainsController::class, 'store'])->name('store');
    Route::delete('/{allowedDomain}', [AllowedDomainsController::class, 'destroy'])->name('destroy');
});

Route::prefix('task-templates')->as('task-templates.')->group(function (): void {
    Route::get('/', [TaskTemplatesController::class, 'index'])->name('index');
    Route::get('/options', [TaskTemplatesController::class, 'options'])->name('options');
    Route::get('/{taskTemplate}', [TaskTemplatesController::class, 'show'])->name('show');
    Route::get('/{taskTemplate}/edit', [TaskTemplatesController::class, 'edit'])->name('edit');
    Route::post('/', [TaskTemplatesController::class, 'store'])->name('store');
    Route::put('/{taskTemplate}', [TaskTemplatesController::class, 'update'])->name('update');
    Route::delete('/{taskTemplate}', [TaskTemplatesController::class, 'destroy'])->name('destroy');
});

Route::prefix('alerts')->as('alerts.')->group(function (): void {
    Route::get('/', [AlertsController::class, 'index'])->name('index');
    Route::get('/create', [AlertsController::class, 'create'])->name('create');
    Route::post('/', [AlertsController::class, 'store'])->name('store');
    Route::post('/summary', AlertSummaryController::class)->middleware('throttle:120,1,alerts')->name('summary');
    Route::get('/{alert}/edit', [AlertsController::class, 'edit'])->name('edit');
    Route::put('/{alert}', [AlertsController::class, 'update'])->name('update');
    Route::post('/{alert}/pause', [AlertsController::class, 'pause'])->name('pause');
    Route::post('/{alert}/resume', [AlertsController::class, 'resume'])->name('resume');
    Route::post('/{alert}/duplicate', [AlertsController::class, 'duplicate'])->name('duplicate');
    Route::delete('/{alert}', [AlertsController::class, 'destroy'])->name('destroy');
});

Route::prefix('security')->as('security.')->group(function (): void {
    Route::get('/', [SecurityEventsController::class, 'index'])->name('index');
    Route::get('/export', [SecurityEventsController::class, 'export'])->middleware('throttle:10,1,exports')->name('export');
    Route::patch('/events/{event}', [SecurityEventsController::class, 'update'])->name('events.update');
});
