<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Users\RemoveUserAvatar;
use App\Actions\Users\UpdateUserAvatar;
use App\Http\Requests\Settings\AvatarUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AvatarController
{
    public function store(AvatarUpdateRequest $request, UpdateUserAvatar $updateUserAvatar): RedirectResponse
    {
        $updateUserAvatar->handle($request->user(), $request->file('avatar'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile icon updated.')]);

        return to_route('profile.edit');
    }

    public function destroy(Request $request, RemoveUserAvatar $removeUserAvatar): RedirectResponse
    {
        $removeUserAvatar->handle($request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile icon removed.')]);

        return to_route('profile.edit');
    }
}
