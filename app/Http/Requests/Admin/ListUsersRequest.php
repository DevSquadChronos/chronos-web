<?php

declare(strict_types = 1);

namespace App\Http\Requests\Admin;

use App\Enums\SortDirection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'search'   => ['nullable', 'string'],
            'page'     => ['nullable', 'integer'],
            'sort_by'  => ['nullable', Rule::in(['id', 'name', 'email', 'created_at'])],
            'sort_dir' => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sort_by'  => $this->sort_by ?? 'id',
            'sort_dir' => $this->sort_dir ?? SortDirection::Desc->value,
        ]);
    }
}
