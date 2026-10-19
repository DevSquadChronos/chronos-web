<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

class DesktopTokenRequest extends FormRequest
{
    /**
     * The verifier bounds and character set are RFC 7636 section 4.1. Rejecting
     * a malformed verifier here keeps the authorization code intact, so a
     * client that simply sent the wrong shape can retry.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code'          => ['required', 'string'],
            'code_verifier' => ['required', 'string', 'min:43', 'max:128', 'regex:/^[A-Za-z0-9\-._~]+$/'],
        ];
    }
}
