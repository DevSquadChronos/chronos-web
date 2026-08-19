<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Enums\SortDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'activeSearch'   => ['nullable', 'string'],
            'activeSort'     => ['nullable', Rule::enum(SortDirection::class)],
            'archivedSearch' => ['nullable', 'string'],
            'archivedSort'   => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    /** @return array{search: ?string, sort: ?string} */
    public function activeFilters(): array
    {
        return [
            'search' => $this->validated('activeSearch'),
            'sort'   => $this->validated('activeSort'),
        ];
    }

    /** @return array{search: ?string, sort: ?string} */
    public function archivedFilters(): array
    {
        return [
            'search' => $this->validated('archivedSearch'),
            'sort'   => $this->validated('archivedSort'),
        ];
    }
}
