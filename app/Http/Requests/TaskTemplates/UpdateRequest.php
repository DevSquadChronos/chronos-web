<?php

declare(strict_types = 1);

namespace App\Http\Requests\TaskTemplates;

use App\Models\Organization;
use App\Models\TaskTemplate;
use Illuminate\Foundation\Http\FormRequest;

class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->taskTemplate());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'                => ['required', 'string', 'max:255', $organization->unique('task_templates', 'name')->ignore($this->taskTemplate())],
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

    private function taskTemplate(): TaskTemplate
    {
        /** @var TaskTemplate $taskTemplate */
        $taskTemplate = $this->route('taskTemplate');

        return $taskTemplate;
    }
}
