<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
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
            'role.*'  => ['string'],
            'person'  => ['nullable'],
        ];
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

    /**
     * @param ?array<int, int> $visibleProjectIds Restrict to these project ids, or null for unrestricted
     * @return ?array<int, int>
     */
    public function projects(?array $visibleProjectIds = null): ?array
    {
        $projects = $this->validated('project');

        if (is_numeric($projects)) {
            $projects = [$projects];
        }

        if (!is_array($projects)) {
            return null;
        }

        $projects = collect($projects)
            ->filter(fn($project) => is_numeric($project))
            ->map(fn($project) => (int) $project)
            ->filter(fn(int $project) => $visibleProjectIds === null || in_array($project, $visibleProjectIds, true))
            ->unique()
            ->values()
            ->all();

        if ($projects === []) {
            return null;
        }

        $existingIds = Project::query()->whereIn('id', $projects)->pluck('id')->all();

        $projects = array_values(array_intersect($projects, $existingIds));

        return $projects === [] ? null : $projects;
    }

    /** @return ?array<int, string> */
    public function roles(bool $canFilterByRole): ?array
    {
        if (!$canFilterByRole) {
            return null;
        }

        $roles = $this->validated('role');

        if (is_string($roles)) {
            $roles = [$roles];
        }

        if (!is_array($roles)) {
            return null;
        }

        $validSlugs = Role::query()
            ->whereNot('slug', DefaultOrganizationRoles::CUSTOM)
            ->pluck('slug')
            ->all();

        $roles = collect($roles)
            ->filter(fn($role) => is_string($role) && in_array($role, $validSlugs, true))
            ->unique()
            ->values()
            ->all();

        return $roles === [] ? null : $roles;
    }

    /** @param ?array<int, int> $visibleUserIds */
    public function person(?array $visibleUserIds = null): ?int
    {
        $person = $this->validated('person');

        if (!is_numeric($person)) {
            return null;
        }

        $person = (int) $person;

        if ($visibleUserIds !== null && !in_array($person, $visibleUserIds, true)) {
            return null;
        }

        /** @var Organization $organization */
        $organization = tenant();

        return $organization->users()->wherePivot('user_id', $person)->exists() ? $person : null;
    }
}
