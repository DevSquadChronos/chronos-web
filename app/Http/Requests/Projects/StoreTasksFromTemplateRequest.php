<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTasksFromTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageTasks', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'tasks'               => ['required', 'array', 'min:1', 'max:200'],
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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('tasks', __('Tasks cannot be added to an archived project.'));
            }
        });
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
