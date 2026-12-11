<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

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
        ];
    }

    /** @return array{search: ?string, sort: ?string} */
    public function filters(): array
    {
        return [
            'search' => $this->validated('search'),
            'sort'   => $this->validated('sort'),
        ];
    }
}
