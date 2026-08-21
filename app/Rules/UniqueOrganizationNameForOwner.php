<?php

declare(strict_types = 1);

namespace App\Rules;

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class UniqueOrganizationNameForOwner implements ValidationRule
{
    public function __construct(
        private readonly User $user,
        private readonly ?Organization $ignoring = null,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $query = $this->user->organizations()
            ->wherePivot('role', DefaultOrganizationRoles::OWNER)
            ->where('organizations.name', $value);

        if ($this->ignoring) {
            $query->where('organizations.id', '!=', $this->ignoring->id);
        }

        if ($query->exists()) {
            $fail('You already own an organization with this name.');
        }
    }
}
