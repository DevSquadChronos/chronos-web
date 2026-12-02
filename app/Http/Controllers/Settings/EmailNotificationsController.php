<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\EmailNotificationsUpdateRequest;
use App\Models\MemberPreference;
use Illuminate\Http\RedirectResponse;

class EmailNotificationsController
{
    /**
     * Saves the signed-in user's email preferences. A user without a preferences row
     * only gets one once a value differs from the defaults.
     */
    public function update(EmailNotificationsUpdateRequest $request): RedirectResponse
    {
        $preference = MemberPreference::query()
            ->firstOrNew(['user_id' => $request->user()?->id])
            ->syncOriginal()
            ->fill($request->validated());

        if ($preference->isDirty()) {
            $preference->save();
        }

        return back();
    }
}
