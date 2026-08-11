<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PasswordUpdateRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * A Google-only account has no password to confirm, so it may set its
     * first password without proving one it was never given.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return array_filter([
            'current_password' => $this->user()?->password !== null
                ? $this->currentPasswordRules()
                : null,
            'password' => $this->passwordRules(),
        ]);
    }
}
