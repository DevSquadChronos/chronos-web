<?php

declare(strict_types = 1);

namespace App\Concerns;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

trait ProfileValidationRules
{
    /**
     * Get the validation rules used to validate user profiles.
     *
     * @return array<string, array<int, ValidationRule|\Illuminate\Validation\Rules\Unique|array<mixed>|string>>
     */
    protected function profileRules(?int $userId = null, bool $checkEmailUniqueness = true): array
    {
        return [
            'name'  => $this->nameRules(),
            'email' => $this->emailRules($userId, $checkEmailUniqueness),
        ];
    }

    /**
     * Get the validation rules used to validate user names.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function nameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }

    /**
     * Get the validation rules used to validate user emails.
     *
     * @return array<int, ValidationRule|\Illuminate\Validation\Rules\Unique|array<mixed>|string>
     */
    protected function emailRules(?int $userId = null, bool $checkUniqueness = true): array
    {
        $rules = ['required', 'string', 'email', 'max:255'];

        if ($checkUniqueness) {
            $rules[] = $userId === null
                ? Rule::unique(User::class)
                : Rule::unique(User::class)->ignore($userId);
        }

        return $rules;
    }
}
