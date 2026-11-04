<?php

declare(strict_types = 1);

use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AlertsController;
use App\Http\Controllers\AlertSummaryController;
use App\Http\Controllers\AllowedDomainsController;
use App\Http\Controllers\EditTimeController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MemberRoleController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\ProjectJiraController;
use App\Http\Controllers\ProjectMembersController;
use App\Http\Controllers\ProjectsController;
use App\Http\Controllers\ProjectTasksController;
use App\Http\Controllers\ScreencastsController;
use App\Http\Controllers\Settings\MonitoringController;
use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Controllers\Settings\RolesController;
use App\Http\Controllers\TaskTemplatesController;
use App\Http\Controllers\TeamDashboardController;
use App\Http\Controllers\UserDashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix('dashboard')->as('dashboard.')->group(function () {
    Route::get('/', [UserDashboardController::class, 'index'])->name('index');
    Route::get('/team', [TeamDashboardController::class, 'index'])->name('team');
    Route::get('/team/export', [TeamDashboardController::class, 'export'])->middleware('throttle:10,1')->name('team.export');
    Route::get('/admin', [AdminDashboardController::class, 'index'])->name('admin');
    Route::get('/export', [UserDashboardController::class, 'export'])->middleware('throttle:10,1')->name('export');
});

Route::prefix('time')->as('time.')->group(function () {
    Route::get('/edit', [EditTimeController::class, 'index'])->name('edit');
    Route::put('/day', [EditTimeController::class, 'updateDay'])->name('day.update');
    Route::put('/timezone', [EditTimeController::class, 'updateTimezone'])->name('timezone.update');
    Route::post('/entries', [EditTimeController::class, 'store'])->name('entries.store');
    Route::put('/entries/{timeEntry}', [EditTimeController::class, 'update'])->name('entries.update');
    Route::delete('/entries/{timeEntry}', [EditTimeController::class, 'destroy'])->name('entries.destroy');
});

Route::prefix('screencasts')->as('screencasts.')->group(function () {
    Route::get('/', [ScreencastsController::class, 'index'])->name('index');
    Route::delete('/', [ScreencastsController::class, 'destroy'])->name('destroy');
});

Route::prefix('settings')->as('organization.')->group(function () {
    Route::get('/general', [OrganizationController::class, 'edit'])->name('edit');
    Route::put('/general', [OrganizationController::class, 'update'])->name('update');
    Route::get('/danger-zone', [OrganizationController::class, 'dangerZone'])->name('dangerZone');
    Route::delete('/danger-zone', [OrganizationController::class, 'destroy'])->name('destroy');
});

Route::prefix('settings/monitoring')->as('monitoring.')->group(function () {
    Route::get('/', [MonitoringController::class, 'edit'])->name('edit');
    Route::put('/', [MonitoringController::class, 'update'])->name('update');
    Route::put('/roles/{role}', [MonitoringController::class, 'updateRole'])->name('roles.update');
    Route::delete('/roles/{role}', [MonitoringController::class, 'destroyRole'])->name('roles.destroy');
    Route::put('/members/{user}', [MonitoringController::class, 'updateMember'])->name('members.update');
    Route::delete('/members/{user}', [MonitoringController::class, 'destroyMember'])->name('members.destroy');
});

Route::prefix('roles')->as('roles.')->group(function () {
    Route::get('/', [RolesController::class, 'index'])->name('index');
    Route::post('/', [RolesController::class, 'store'])->name('store');
    Route::patch('/{role}', [RolesController::class, 'update'])->name('update');
    Route::patch('/{role}/permissions', [RolesController::class, 'updatePermission'])->name('permissions.update');
    Route::delete('/{role}', [RolesController::class, 'destroy'])->name('destroy');
});

Route::prefix('projects')->as('projects.')->group(function () {
    Route::get('/', [ProjectsController::class, 'index'])->name('index');
    Route::get('/{project}', [ProjectsController::class, 'show'])->name('show');
    Route::post('/', [ProjectsController::class, 'store'])->name('store');
    Route::put('/{project}', [ProjectsController::class, 'update'])->name('update');
    Route::post('/{project}/archive', [ProjectsController::class, 'archive'])->name('archive');
    Route::post('/{project}/restore', [ProjectsController::class, 'restore'])->name('restore');
    Route::post('/{project}/members', [ProjectMembersController::class, 'store'])->name('members.store');
    Route::delete('/{project}/members/{user}', [ProjectMembersController::class, 'destroy'])->name('members.destroy');
    Route::post('/{project}/tasks', [ProjectTasksController::class, 'store'])->name('tasks.store');
    Route::post('/{project}/tasks/from-template', [ProjectTasksController::class, 'storeFromTemplate'])->name('tasks.storeFromTemplate');
    Route::put('/{project}/tasks/{task}', [ProjectTasksController::class, 'update'])->name('tasks.update');
    Route::delete('/{project}/tasks/{task}', [ProjectTasksController::class, 'destroy'])->name('tasks.destroy');
    Route::get('/{project}/settings', [ProjectJiraController::class, 'edit'])->name('settings.edit');
    Route::post('/{project}/jira', [ProjectJiraController::class, 'store'])->name('jira.store');
    Route::post('/{project}/jira/board', [ProjectJiraController::class, 'selectBoard'])->name('jira.board.store');
    Route::put('/{project}/jira/rate', [ProjectJiraController::class, 'updateRate'])->name('jira.rate.update');
    Route::post('/{project}/jira/sprint-import', [ProjectJiraController::class, 'startSprintImport'])->name('jira.sprintImport.store');
    Route::delete('/{project}/jira', [ProjectJiraController::class, 'destroy'])->name('jira.destroy');
});

Route::prefix('invitations')->as('invitations.')->group(function () {
    Route::post('/', [InvitationController::class, 'store'])->name('store');
    Route::post('/{invitation}/resend', [InvitationController::class, 'resend'])->name('resend');
    Route::delete('/{invitation}', [InvitationController::class, 'destroy'])->name('destroy');
});

Route::prefix('members')->as('members.')->group(function () {
    Route::get('/', [MembersController::class, 'index'])->name('index');
    Route::get('/{user}', [MembersController::class, 'show'])->name('show');
    Route::patch('/{user}/role', [MemberRoleController::class, 'update'])->name('role.update');
    Route::post('/{user}/deactivate', [MembersController::class, 'deactivate'])->name('deactivate');
    Route::post('/{user}/reactivate', [MembersController::class, 'reactivate'])->name('reactivate');
});

Route::prefix('allowed-domains')->as('allowed-domains.')->group(function () {
    Route::post('/', [AllowedDomainsController::class, 'store'])->name('store');
    Route::delete('/{allowedDomain}', [AllowedDomainsController::class, 'destroy'])->name('destroy');
});

Route::prefix('task-templates')->as('task-templates.')->group(function () {
    Route::get('/', [TaskTemplatesController::class, 'index'])->name('index');
    Route::get('/options', [TaskTemplatesController::class, 'options'])->name('options');
    Route::get('/{taskTemplate}', [TaskTemplatesController::class, 'show'])->name('show');
    Route::get('/{taskTemplate}/edit', [TaskTemplatesController::class, 'edit'])->name('edit');
    Route::post('/', [TaskTemplatesController::class, 'store'])->name('store');
    Route::put('/{taskTemplate}', [TaskTemplatesController::class, 'update'])->name('update');
    Route::delete('/{taskTemplate}', [TaskTemplatesController::class, 'destroy'])->name('destroy');
});

Route::prefix('alerts')->as('alerts.')->group(function () {
    Route::get('/', [AlertsController::class, 'index'])->name('index');
    Route::get('/create', [AlertsController::class, 'create'])->name('create');
    Route::post('/', [AlertsController::class, 'store'])->name('store');
    Route::post('/summary', AlertSummaryController::class)->middleware('throttle:120,1')->name('summary');
    Route::get('/{alert}/edit', [AlertsController::class, 'edit'])->name('edit');
    Route::put('/{alert}', [AlertsController::class, 'update'])->name('update');
    Route::post('/{alert}/pause', [AlertsController::class, 'pause'])->name('pause');
    Route::post('/{alert}/resume', [AlertsController::class, 'resume'])->name('resume');
    Route::post('/{alert}/duplicate', [AlertsController::class, 'duplicate'])->name('duplicate');
    Route::delete('/{alert}', [AlertsController::class, 'destroy'])->name('destroy');
});
