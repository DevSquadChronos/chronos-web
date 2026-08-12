<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Concerns\PasswordValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ProfileDeleteRequest extends FormRequest
{
    use PasswordValidationRules;

    /**
     * Get the validation rules that apply to the request.
     *
     * A Google-only account has no password to confirm, so there's
     * nothing to check — the account is deletable on confirmation alone.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        if ($this->user()?->password === null) {
            return [];
        }

        return [
            'password' => $this->currentPasswordRules(),
        ];
    }
}
