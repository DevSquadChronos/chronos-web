<?php

declare(strict_types = 1);

namespace App\Rules;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NoReportingCycle implements ValidationRule
{
    public function __construct(
        private readonly Organization $organization,
        private readonly User $reporter,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $managerId = (int) $value;

        $visited = [$this->reporter->id => true];

        while ($managerId !== 0) {
            if (isset($visited[$managerId])) {
                $fail(__('The selected Product Manager would create a reporting cycle.'));

                return;
            }

            $visited[$managerId] = true;

            $managerId = (int) OrganizationUser::query()
                ->where('organization_id', $this->organization->id)
                ->where('user_id', $managerId)
                ->value('reports_to_user_id');
        }
    }
}
