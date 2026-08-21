<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

use App\Models\TaskTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', TaskTemplate::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name'                => ['required', 'string', 'max:255', Rule::unique('task_templates', 'name')],
            'description'         => ['nullable', 'string', 'max:1000'],
            'tasks'               => ['required', 'array', 'min:1'],
            'tasks.*.title'       => ['required', 'string', 'max:255'],
            'tasks.*.description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'tasks.*.title.required' => 'The task title is required.',
        ];
    }
}
