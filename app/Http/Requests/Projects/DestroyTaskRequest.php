<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class DestroyTaskRequest extends FormRequest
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
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('task', __('Tasks cannot be deleted from an archived project.'));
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
