<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

use App\Models\Organization;
use App\Models\TaskTemplate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Unique;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', TaskTemplate::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'                => ['required', 'string', $this->nameLengthRule(), $this->uniqueNameRule($organization)],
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
            'tasks.*.title.max'       => __('The tasks title field must not be greater than 255 characters.'),
            'tasks.*.title.required'  => __('The task title is required.'),
            'tasks.*.description.max' => __('The task description field must not be greater than 1000 characters.'),
        ];
    }

    /** Template names are at most 50 characters. */
    protected function nameLengthRule(): mixed
    {
        return 'max:50';
    }

    /** Template names are unique within the organization. */
    protected function uniqueNameRule(Organization $organization): Unique
    {
        return $organization->unique('task_templates', 'name');
    }
}
