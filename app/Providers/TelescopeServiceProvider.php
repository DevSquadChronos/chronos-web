<?php

declare(strict_types = 1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Laravel\Telescope\TelescopeApplicationServiceProvider;

class TelescopeServiceProvider extends TelescopeApplicationServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Telescope::night();

        $this->hideSensitiveRequestDetails();

        $isLocal = $this->app->environment('local');

        Telescope::filter(function (IncomingEntry $entry) use ($isLocal) {
            if ($entry->type === 'request' && $this->isExcludedAuthRequest($entry)) {
                return false;
            }

            return $isLocal
                   || $entry->isReportableException()
                   || $entry->isFailedRequest()
                   || $entry->isFailedJob()
                   || $entry->isScheduledTask()
                   || $entry->hasMonitoredTag();
        });
    }

    private function isExcludedAuthRequest(IncomingEntry $entry): bool
    {
        $uri = (string) ($entry->content['uri'] ?? '');

        return str_starts_with($uri, 'api/auth/')
            || str_starts_with($uri, 'user/two-factor')
            || str_starts_with($uri, 'user/confirmed-two-factor')
            || str_starts_with($uri, 'two-factor-challenge')
            || str_starts_with($uri, 'oauth/authorize');
    }

    /**
     * Prevent sensitive request details from being logged by Telescope.
     */
    protected function hideSensitiveRequestDetails(): void
    {
        Telescope::hideRequestParameters(['password', 'token', 'client_secret', 'code', 'access_token', 'refresh_token', 'code_verifier', 'auth_token', 'authToken', 'authRequest', 'csrfToken', 'url', 'previous_url', 'recovery_code', 'details', 'inertia.flash_data.mcpToken', 'inertia.flash_data.externalApiKey']);
        Telescope::hideResponseParameters(['client_secret', 'code', 'access_token', 'refresh_token', 'secretKey', 'svg', 'url', 'flash.mcpToken', 'flash.externalApiKey']);

        if ($this->app->environment('local')) {
            return;
        }

        Telescope::hideRequestParameters(['_token']);

        Telescope::hideRequestHeaders([
            'cookie',
            'x-csrf-token',
            'x-xsrf-token',
        ]);
    }

    /**
     * Register the Telescope gate.
     *
     * This gate determines who can access Telescope in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewTelescope', function (User $user) {
            return in_array($user->email, [
                //
            ]);
        });
    }
}
