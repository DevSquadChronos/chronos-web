<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController
{
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        $twoFactorEnabled = $user->hasEnabledTwoFactorAuthentication();

        /** @var Collection<int, Organization> $requiringOrganizations */
        $requiringOrganizations = $user->organizations()
            ->wherePivotNull('deactivated_at')
            ->whereNotNull('organizations.two_factor_required_at')
            ->orderBy('organizations.name')
            ->get();

        $props = [
            'passwordRules'           => Password::defaults()->toPasswordRulesString(),
            'hasPassword'             => $user->password !== null,
            'twoFactorEnabled'        => $twoFactorEnabled,
            'twoFactorPending'        => !$twoFactorEnabled && $user->two_factor_secret !== null,
            'requiredByOrganizations' => $requiringOrganizations
                ->map(fn(Organization $organization) => [
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                ])
                ->all(),
        ];

        return Inertia::render('settings/security', $props);
    }

    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Password updated.')]);

        return back();
    }
}
