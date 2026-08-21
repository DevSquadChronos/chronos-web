<?php

declare(strict_types = 1);

namespace App\Http\Responses\Auth;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;

/**
 * Always reports the same neutral outcome, whether the e-mail
 * address actually has an account, so the response can't be used to
 * enumerate which addresses are registered.
 */
class PasswordResetLinkSentResponse implements SuccessfulPasswordResetLinkRequestResponse
{
    /**
     * @param  Request  $request
     */
    public function toResponse($request)
    {
        $message = __("If an account exists for that email address, we've sent a password reset link.");

        return $request->wantsJson()
            ? new JsonResponse(['message' => $message], 200)
            : back()->with('status', $message);
    }
}
