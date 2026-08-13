<?php

declare(strict_types = 1);

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Thrown once registration input has been validated and processed, to stop
 * Fortify's controller from logging in the request before returning a
 * response identical to the one used for a duplicate-email attempt.
 */
class RegistrationPendingVerification extends Exception
{
    public function render(Request $request): RedirectResponse
    {
        return redirect()->route('login')->with(
            'status',
            'If the details you provided are valid, we\'ve sent you an email to continue.',
        );
    }
}
