<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class JiraOAuthCallbackController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $organization = $request->session()->get('jira_oauth.organization');

        if (!is_string($organization)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => JiraConnectionFailed::authorizationFailed()->getMessage()]);

            return to_route('home');
        }

        return to_route('integrations.jira.callback', [
            'organization' => $organization,
            ...$request->only(['code', 'state', 'error']),
        ]);
    }
}
