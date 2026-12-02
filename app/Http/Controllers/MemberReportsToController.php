<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Members\UpdateMemberReportsTo;
use App\Http\Requests\UpdateMemberReportsToRequest;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberReportsToController
{
    public function update(UpdateMemberReportsToRequest $request, User $user, UpdateMemberReportsTo $updateMemberReportsTo): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $reportsToUserId = $request->integer('reports_to') ?: null;

        $updateMemberReportsTo->handle($organization, $user, $reportsToUserId);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reporting line updated successfully.')]);

        return back();
    }
}
