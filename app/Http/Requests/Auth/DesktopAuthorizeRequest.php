<?php

declare(strict_types = 1);

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Inertia\Inertia;

class DesktopAuthorizeRequest extends FormRequest
{
    /**
     * The desktop client proves it started the attempt with PKCE, so the
     * challenge must be a base64url SHA-256 digest (always 43 unpadded
     * characters) and the redirect target must match the one configured
     * destination exactly — a prefix check would accept dtt-app://evil/callback.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'state'                 => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9\-._~]+$/'],
            'code_challenge'        => ['required', 'string', 'size:43', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'code_challenge_method' => ['required', 'in:S256'],
            'redirect_uri'          => ['required', 'string', 'in:' . config('services.dtt_app.callback_uri')],
        ];
    }

    /**
     * A bad authorization request is a dead end, not something to send back to
     * a form: there is no form, and redirecting would hand the caller a URL it
     * could follow. The browser gets the error page and a 400, and the reason
     * is deliberately not itemised — the desktop app shows one generic message.
     */
    #[\Override]
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            Inertia::render('auth/desktop-authorized', [
                'email'       => null,
                'callbackUrl' => null,
                'error'       => 'invalid_request',
            ])->toResponse($this)->setStatusCode(400),
        );
    }
}
