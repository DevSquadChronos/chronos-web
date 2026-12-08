<?php

declare(strict_types = 1);

namespace App\Http\Requests\Members;

use App\Enums\InvitationStatus;
use App\Enums\MemberStatus;
use App\Enums\SortDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'membersSearch' => ['nullable', 'string'],
            'membersRole'   => ['nullable', 'string'],
            'membersStatus' => ['nullable', Rule::enum(MemberStatus::class)],
            'membersSort'   => ['nullable', Rule::enum(SortDirection::class)],
            'pendingSearch' => ['nullable', 'string'],
            'pendingRole'   => ['nullable', 'string'],
            'pendingStatus' => ['nullable', Rule::enum(InvitationStatus::class)],
            'pendingSort'   => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    /** @return array{search: ?string, role: ?string, status: MemberStatus, sort: ?string} */
    public function membersFilters(): array
    {
        return [
            'search' => $this->validated('membersSearch'),
            'role'   => $this->validated('membersRole'),
            'status' => MemberStatus::from($this->validated('membersStatus') ?? MemberStatus::All->value),
            'sort'   => $this->validated('membersSort'),
        ];
    }

    /** @return array{search: ?string, role: ?string, status: ?InvitationStatus, sort: ?string} */
    public function pendingFilters(): array
    {
        return [
            'search' => $this->validated('pendingSearch'),
            'role'   => $this->validated('pendingRole'),
            'status' => InvitationStatus::tryFrom((string) $this->validated('pendingStatus')),
            'sort'   => $this->validated('pendingSort'),
        ];
    }
}
