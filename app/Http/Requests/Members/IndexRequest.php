<?php

declare(strict_types = 1);

namespace App\Http\Requests\Members;

use App\Enums\SortDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'membersSearch'    => ['nullable', 'string'],
            'membersRole'      => ['nullable', 'string'],
            'membersStatus'    => ['nullable', Rule::in(['active', 'deactivated'])],
            'membersSort'      => ['nullable', Rule::enum(SortDirection::class)],
            'pendingSearch'    => ['nullable', 'string'],
            'pendingRole'      => ['nullable', 'string'],
            'pendingInvitedBy' => ['nullable', 'string'],
            'pendingStatus'    => ['nullable', Rule::in(['pending', 'expired'])],
            'pendingSort'      => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    /** @return array{search: ?string, role: ?string, status: string, sort: ?string} */
    public function membersFilters(): array
    {
        return [
            'search' => $this->validated('membersSearch'),
            'role'   => $this->validated('membersRole'),
            'status' => $this->validated('membersStatus') ?? 'active',
            'sort'   => $this->validated('membersSort'),
        ];
    }

    /** @return array{search: ?string, role: ?string, invitedBy: ?string, status: ?string, sort: ?string} */
    public function pendingFilters(): array
    {
        return [
            'search'    => $this->validated('pendingSearch'),
            'role'      => $this->validated('pendingRole'),
            'invitedBy' => $this->validated('pendingInvitedBy'),
            'status'    => $this->validated('pendingStatus'),
            'sort'      => $this->validated('pendingSort'),
        ];
    }
}
