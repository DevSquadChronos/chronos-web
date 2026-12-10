<?php

declare(strict_types = 1);

namespace App\Actions\Auth;

use App\Models\PlatformSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RedirectMemberWithoutActiveOrganization
{
    public function handle(Request $request): RedirectResponse
    {
        if (PlatformSetting::current()->allow_organization_creation) {
            return redirect()->route('onboarding.organization.create');
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'email' => __('Your account has been deactivated. Contact your organization administrator.'),
        ]);
    }
}
