<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\DeleteAccount;
use App\Actions\Users\DeleteAvatarFile;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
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
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('settings/danger-zone', [
            'hasPassword'        => $user->password !== null,
            'ownershipTransfers' => $this->ownershipTransfers($user),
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

    public function destroy(ProfileDeleteRequest $request, DeleteAccount $deleteAccount, DeleteAvatarFile $deleteAvatarFile): RedirectResponse
    {
        /** @var User $user */
        $user       = $request->user();
        $avatarPath = $user->avatar_path;

        $newOwnerIds = [];

        foreach ((array) $request->validated('new_owners', []) as $organizationId => $userId) {
            $newOwnerIds[(int) $organizationId] = (int) $userId;
        }

        $deleteAccount->handle($user, $newOwnerIds);

        if ($avatarPath !== null) {
            $deleteAvatarFile->handle($user->id, $avatarPath);
        }

        $user->setRememberToken(null);
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    /**
     * @return list<array{organization: array{id: int, name: string}, candidates: list<array{id: int, name: string, email: string, role: string}>}>
     */
    private function ownershipTransfers(User $user): array
    {
        $organizations = $user->ownedOrganizationsRequiringTransfer()
            ->orderBy('organizations.name')
            ->cursor()
            ->collect();

        $candidates = OrganizationUser::query()
            ->join('users', 'users.id', '=', 'organization_user.user_id')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->whereIn('organization_user.organization_id', $organizations->map(fn(Organization $organization): int => $organization->id)->all())
            ->where('organization_user.user_id', '!=', $user->id)
            ->whereNull('organization_user.deactivated_at')
            ->orderBy('users.name')
            ->get(['organization_user.organization_id', 'users.id', 'users.name', 'users.email', 'roles.name as role_name'])
            ->groupBy('organization_id');

        return array_values($organizations
            ->map(fn(Organization $organization): array => [
                'organization' => ['id' => $organization->id, 'name' => $organization->name],
                'candidates'   => array_values($candidates->get($organization->id, collect())
                    ->map(fn(OrganizationUser $candidate): array => [
                        'id'    => (int) $candidate->getAttribute('id'),
                        'name'  => (string) $candidate->getAttribute('name'),
                        'email' => (string) $candidate->getAttribute('email'),
                        'role'  => (string) $candidate->getAttribute('role_name'),
                    ])
                    ->all()),
            ])
            ->all());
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
