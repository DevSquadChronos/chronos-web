<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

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
            'members'   => ['nullable', 'array'],
            'members.*' => ['nullable'],
            'manager'   => ['nullable', 'integer'],
        ];
    }
}
