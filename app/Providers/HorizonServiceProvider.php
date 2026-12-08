<?php

declare(strict_types = 1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     * The email must be verified: registration is open, so an unverified
     * account could otherwise claim an allowed address.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn(?User $user = null): bool => $user?->hasVerifiedEmail() === true
            && in_array($user->email, config('horizon.allowed_emails'), true));
    }
}
