<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\GoogleCalendar\ConnectGoogleCalendar;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

readonly class GoogleCalendarOAuthCallbackController
{
    public function __construct(private ConnectGoogleCalendar $connectGoogleCalendar) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $oauth = $request->session()->pull(GoogleCalendarIntegrationController::OAUTH_SESSION_KEY);

        /** @var User $user */
        $user = $request->user();

        if (!is_array($oauth) || !is_string($oauth['organization'] ?? null) || ($oauth['user_id'] ?? null) !== $user->id) {
            return $this->failed(to_route('home'), GoogleCalendarConnectionFailed::authorizationFailed()->getMessage());
        }

        $redirect = to_route('integrations.index', ['organization' => $oauth['organization']]);
        $failure  = $this->connectionFailure($request, $user);

        if (!is_null($failure)) {
            return $this->failed($redirect, $failure);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google Calendar connected')]);

        return $redirect;
    }

    /**
     * The message to show when the member cancelled on Google or the connection failed, null once connected.
     */
    private function connectionFailure(Request $request, User $user): ?string
    {
        if ($request->query->has('error')) {
            return __('Google Calendar was not connected.');
        }

        try {
            $this->connectGoogleCalendar->handle($user);
        } catch (GoogleCalendarConnectionFailed $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    private function failed(RedirectResponse $redirect, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $redirect;
    }
}
