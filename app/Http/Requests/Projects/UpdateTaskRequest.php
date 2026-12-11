<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->task()->project_id === $this->project()->id
            && $this->user()->can('manageTasks', $this->project())
            && !$this->task()->is_from_jira;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title'       => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', __('Tasks cannot be edited in an archived project.'));
            }
        });
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }

    private function task(): Task
    {
        /** @var Task $task */
        $task = $this->route('task');

        return $task;
    }
}
