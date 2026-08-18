<?php

declare(strict_types = 1);

namespace App\Exceptions\Auth;

use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
