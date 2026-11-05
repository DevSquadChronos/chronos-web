<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\GoogleCalendar\ConnectGoogleCalendar;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

class GoogleCalendarOAuthCallbackController
{
    public function __construct(private readonly ConnectGoogleCalendar $connectGoogleCalendar) {}

    public function __invoke(Request $request): RedirectResponse
    {
        $oauth = $request->session()->pull(GoogleCalendarIntegrationController::OAUTH_SESSION_KEY);

        /** @var User $user */
        $user = $request->user();

        if (!is_array($oauth) || !is_string($oauth['organization'] ?? null) || ($oauth['user_id'] ?? null) !== $user->id) {
            return $this->failed(to_route('home'), GoogleCalendarConnectionFailed::authorizationFailed()->getMessage());
        }

        $redirect = to_route('integrations.index', ['organization' => $oauth['organization']]);

        if ($request->query->has('error')) {
            return $this->failed($redirect, __('Google Calendar was not connected.'));
        }

        try {
            /** @var AbstractProvider $provider */
            $provider   = Socialite::driver('google');
            $googleUser = $provider->redirectUrl((string) config('services.google.calendar_redirect'))->user();
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed($redirect, GoogleCalendarConnectionFailed::authorizationFailed()->getMessage());
        }

        if (!$googleUser instanceof SocialiteUser) {
            return $this->failed($redirect, GoogleCalendarConnectionFailed::authorizationFailed()->getMessage());
        }

        try {
            $this->connectGoogleCalendar->handle($user, $googleUser);
        } catch (GoogleCalendarConnectionFailed $exception) {
            return $this->failed($redirect, $exception->getMessage());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google Calendar connected')]);

        return $redirect;
    }

    private function failed(RedirectResponse $redirect, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $redirect;
    }
}
