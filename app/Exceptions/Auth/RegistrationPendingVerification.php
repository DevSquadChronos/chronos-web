<?php

declare(strict_types = 1);

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\RedirectResponse;

class RegistrationPendingVerification extends Exception
{
    public function render(): RedirectResponse
    {
        return redirect()->route('login')->with(
            'status',
            __("If the details you provided are valid, we've sent you an email to continue."),
        );
    }
}
