<?php

declare(strict_types = 1);

namespace App\Http\Responses\Auth;

use App\Actions\Invitations\AcceptOrganizationInvitation;
use App\Models\OrganizationInvitation;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Fortify;

class LoginResponse implements LoginResponseContract
{
    public function __construct(private readonly AcceptOrganizationInvitation $accept) {}

    /**
     * @param  Request  $request
     */
    public function toResponse($request)
    {
        $token = $request->session()->pull('pending_invitation_token');

        if ($token !== null) {
            $invitation = OrganizationInvitation::query()->where('token', $token)->first();

            if ($invitation !== null && $invitation->isPending()) {
                $this->accept->handle($invitation, $request->user());

                return $request->wantsJson()
                    ? response()->json(['two_factor' => false])
                    : redirect()->route('home');
            }
        }

        return $request->wantsJson()
            ? response()->json(['two_factor' => false])
            : redirect()->intended(Fortify::redirects('login'));
    }
}
