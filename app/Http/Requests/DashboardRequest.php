<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Models\Project;
use App\Support\DashboardQuery;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;

class DashboardRequest extends FormRequest
{
    private const array VALID_RANGES = [7, 14, 30];

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'range'   => ['nullable'],
            'project' => ['nullable'],
            'role'    => ['nullable'],
            'person'  => ['nullable'],
        ];
    }

    public function dashboardQuery(): DashboardQuery
    {
        return new DashboardQuery(
            range: $this->range(),
            projectId: $this->project(),
            roleSlug: $this->role(),
            userId: $this->person(),
        );
    }

    public function range(): int
    {
        $range = $this->validated('range');

        if (!is_numeric($range)) {
            return self::VALID_RANGES[0];
        }

        $range = (int) $range;

        return in_array($range, self::VALID_RANGES, true) ? $range : self::VALID_RANGES[0];
    }

    public function project(): ?int
    {
        $project = $this->validated('project');

        if (!is_numeric($project)) {
            return null;
        }

        $project = (int) $project;

        return Project::query()->whereKey($project)->exists() ? $project : null;
    }

    public function role(): ?string
    {
        $role = $this->validated('role');

        if (!is_string($role)) {
            return null;
        }

        return in_array($role, DefaultOrganizationRoles::builtIn(), true) ? $role : null;
    }

    public function person(): ?int
    {
        $person = $this->validated('person');

        if (!is_numeric($person)) {
            return null;
        }

        $person = (int) $person;

        /** @var Organization $organization */
        $organization = tenant();

        return $organization->users()->wherePivot('user_id', $person)->exists() ? $person : null;
    }
}
