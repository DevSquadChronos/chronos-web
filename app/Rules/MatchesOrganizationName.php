<?php

declare(strict_types = 1);

namespace App\Rules;

use App\Models\Organization;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class MatchesOrganizationName implements ValidationRule
{
    public function __construct(private readonly Organization $organization) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== $this->organization->name) {
            $fail(__('The organization name does not match.'));
        }
    }
}
