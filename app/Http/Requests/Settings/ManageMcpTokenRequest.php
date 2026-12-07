<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class ManageMcpTokenRequest extends FormRequest
{
    /**
     * Like the desktop sign-in, an impersonation session must never mint or
     * revoke a token: a new one would outlive the session it came from by weeks.
     */
    public function authorize(): bool
    {
        return !$this->session()->has('impersonate');
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [];
    }
}
