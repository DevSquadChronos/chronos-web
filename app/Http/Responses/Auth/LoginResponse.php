<?php

declare(strict_types = 1);

namespace App\Http\Responses\Auth;

use App\Actions\Invitations\CompletePendingInvitation;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;

class LoginResponse implements LoginResponseContract, TwoFactorLoginResponseContract
{
    public function __construct(private readonly CompletePendingInvitation $completePendingInvitation) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request)
    {
        if ($this->completePendingInvitation->handle($request, $request->user())) {
            return $request->wantsJson()
                ? response()->json(['two_factor' => false])
                : redirect()->intended(route('home'));
        }

        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->intended(Fortify::redirects('login'));
    }
}
