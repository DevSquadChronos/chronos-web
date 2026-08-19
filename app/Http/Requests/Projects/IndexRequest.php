<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Enums\ProjectStatus;
use App\Enums\SortDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string'],
            'sort'   => ['nullable', Rule::enum(SortDirection::class)],
            'status' => ['nullable', Rule::enum(ProjectStatus::class)],
        ];
    }

    /** @return array{search: ?string, sort: ?string, status: string} */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'sort'   => $this->validated('sort'),
            'status' => $this->status()->value,
        ];
    }

    public function status(): ProjectStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? ProjectStatus::from($status) : ProjectStatus::Active;
    }
}
