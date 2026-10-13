<?php

declare(strict_types = 1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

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
}
