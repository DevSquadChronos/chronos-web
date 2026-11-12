<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\GoogleCalendar\ConnectGoogleCalendar;
use App\Actions\GoogleCalendar\DisconnectGoogleCalendar;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class GoogleCalendarIntegrationController
{
    public const string OAUTH_SESSION_KEY = 'google_calendar_oauth';

    public function connect(Request $request): SymfonyResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $request->session()->put(self::OAUTH_SESSION_KEY, [
            'organization' => $organization->slug,
            'user_id'      => $request->user()->id,
        ]);

        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('google');

        return Inertia::location($provider
            ->redirectUrl((string) config('services.google.calendar_redirect'))
            ->scopes([ConnectGoogleCalendar::CALENDAR_SCOPE])
            ->with(['access_type' => 'offline', 'prompt' => 'consent select_account'])
            ->redirect()
            ->getTargetUrl());
    }

    public function destroy(Request $request, DisconnectGoogleCalendar $disconnect): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        $connection   = $request->user()->googleCalendarConnection;

        if ($connection !== null) {
            $disconnect->handle($connection);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Google Calendar disconnected')]);

        return to_route('integrations.index', ['organization' => $organization->slug]);
    }
}
