<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\RemoveUserAvatar;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    public function edit(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('settings/profile', [
            'mustVerifyEmail'             => $user instanceof MustVerifyEmail,
            'status'                      => $request->session()->get('status'),
            'hasUploadedAvatar'           => !is_null($user?->avatar_path),
            'canReceiveWeeklyTeamSummary' => $user !== null && $this->canReceiveWeeklyTeamSummary($user),
            'weeklyTeamSummaryEnabled'    => $user?->preferences->weekly_team_summary_enabled ?? true,
        ]);
    }

    public function dangerZone(Request $request): Response
    {
        return Inertia::render('settings/danger-zone', [
            'hasPassword' => $request->user()?->password !== null,
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    public function destroy(ProfileDeleteRequest $request, RemoveUserAvatar $removeUserAvatar): RedirectResponse
    {
        $user = $request->user();

        $removeUserAvatar->handle($user);

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * Owners, admins and managers of any organization get the weekly team summary.
     */
    private function canReceiveWeeklyTeamSummary(User $user): bool
    {
        return DB::table('organization_user')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.user_id', $user->id)
            ->whereNull('organization_user.deactivated_at')
            ->whereIn('roles.slug', [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN, DefaultOrganizationRoles::MANAGER])
            ->exists();
    }
}
