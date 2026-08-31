<?php

declare(strict_types = 1);

namespace App\Concerns;

use App\Models\Organization;
use App\Models\User;
use App\Rules\UniqueOrganizationNameForOwner;
use Illuminate\Contracts\Validation\ValidationRule;

trait OrganizationValidationRules
{
    /**
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function organizationNameRules(User $user, ?Organization $ignoring = null): array
    {
        return [
            'required',
            'string',
            'min:2',
            'max:60',
            new UniqueOrganizationNameForOwner($user, $ignoring),
        ];
    }
}
