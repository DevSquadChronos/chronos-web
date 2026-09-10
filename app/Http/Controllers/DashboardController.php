<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Dashboard\ResolveGetStartedChecklist;
use App\Http\Requests\Dashboard\DismissGetStartedRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController
{
    public function __invoke(ResolveGetStartedChecklist $checklist): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = Auth::user();

        return Inertia::render('dashboard', [
            'getStarted' => $checklist->handle($user, $organization),
        ]);
    }

    public function destroyGetStarted(
        DismissGetStartedRequest $request,
        ResolveGetStartedChecklist $checklist,
    ): RedirectResponse {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        $checklist->ownerMembership($user, $organization)?->dismissGetStarted();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Checklist dismissed.')]);

        return back();
    }
}
