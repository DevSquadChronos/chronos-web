<?php

declare(strict_types = 1);

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\MemberPermissionController;
use App\Http\Controllers\MemberRoleController;
use App\Http\Controllers\MembersController;
use App\Http\Controllers\Settings\OrganizationController;
use App\Http\Controllers\Settings\RolesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| These routes are registered in bootstrap/app.php inside a group that is
| prefixed with `{organization}` and protected by InitializeTenancyByPath
| plus EnsureOrganizationMembership, so `tenant()` always resolves to the
| Organization identified by the URL's slug.
|
*/

Route::get('dashboard', DashboardController::class)->name('dashboard');

Route::get('settings/organization', [OrganizationController::class, 'edit'])->name('organization.edit');
Route::put('settings/organization', [OrganizationController::class, 'update'])->name('organization.update');

Route::get('roles', [RolesController::class, 'index'])->name('roles.index');

Route::get('members', [MembersController::class, 'index'])->name('members.index');
Route::get('members/{user}', [MembersController::class, 'show'])->name('members.show');
Route::patch('members/{user}/role', [MemberRoleController::class, 'update'])->name('members.role.update');
Route::patch('members/{user}/permissions', [MemberPermissionController::class, 'update'])->name('members.permissions.update');

Route::post('invitations', [InvitationController::class, 'store'])->name('invitations.store');
Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
