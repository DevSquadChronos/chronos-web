<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Enums\ProjectStatus;
use App\Enums\SortDirection;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'tab'       => ['nullable', Rule::in(['all', 'active', 'archived'])],
            'search'    => ['nullable', 'string'],
            'sort'      => ['nullable', Rule::enum(SortDirection::class)],
            'manager'   => ['nullable'],
            'members'   => ['nullable', 'array'],
            'members.*' => ['nullable'],
        ];
    }

    public function tab(): ?ProjectStatus
    {
        return match ($this->validated('tab')) {
            'active'   => ProjectStatus::Active,
            'archived' => ProjectStatus::Archived,
            default    => null,
        };
    }

    /** @return array{tab: ?string, search: ?string, sort: ?string, manager: ?string, members: array<int, string>} */
    public function filters(): array
    {
        return [
            'tab'     => $this->validated('tab') ?? 'all',
            'search'  => $this->validated('search'),
            'sort'    => $this->validated('sort'),
            'manager' => $this->manager() !== null ? (string) $this->manager() : null,
            'members' => array_map(strval(...), $this->members()),
        ];
    }

    public function manager(): ?int
    {
        $manager = $this->validated('manager');

        if (!is_numeric($manager)) {
            return null;
        }

        $manager = (int) $manager;

        /** @var Organization $organization */
        $organization = tenant();

        return $organization->users()->wherePivot('user_id', $manager)->exists() ? $manager : null;
    }

    /** @return array<int, int> */
    public function members(): array
    {
        $members = $this->validated('members');

        if (!is_array($members)) {
            return [];
        }

        /** @var Organization $organization */
        $organization = tenant();
        $memberIds    = $organization->users()->pluck('users.id')->all();

        return collect($members)
            ->filter(fn($member) => is_numeric($member))
            ->map(fn($member) => (int) $member)
            ->filter(fn(int $member) => in_array($member, $memberIds, true))
            ->unique()
            ->values()
            ->all();
    }
}
