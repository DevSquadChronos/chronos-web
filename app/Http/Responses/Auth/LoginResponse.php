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
        $completedInvitation = $this->completePendingInvitation->handle($request, $request->user());

        if ($request->wantsJson()) {
            return response()->json(['two_factor' => false]);
        }

        if ($completedInvitation) {
            return redirect()->intended(route('home'));
        }

        return redirect()->intended(Fortify::redirects('login'));
    }
}
