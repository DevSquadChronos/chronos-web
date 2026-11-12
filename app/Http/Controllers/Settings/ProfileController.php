<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\RemoveUserAvatar;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController
{
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail'   => $request->user() instanceof MustVerifyEmail,
            'status'            => $request->session()->get('status'),
            'hasUploadedAvatar' => !is_null($request->user()?->avatar_path),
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
}
