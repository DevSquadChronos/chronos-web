<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ChecksActiveMembership;
use App\Models\Project;
use App\Models\Task;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

class UpdateTaskRequest extends FormRequest
{
    use ChecksActiveMembership;

    public function authorize(): bool
    {
        return $this->task()->project_id === $this->project()->id
            && $this->user()->can('manageTasks', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'title'            => ['required', 'string', 'max:255'],
            'description'      => ['nullable', 'string', 'max:1000'],
            'assigned_user_id' => [
                'nullable',
                'integer',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === $this->task()->assigned_user_id) {
                        return;
                    }

                    $isMember = DB::table('project_user')
                        ->where('project_id', $this->project()->id)
                        ->where('user_id', $value)
                        ->exists();

                    if (!$isMember || !$this->isActiveOrganizationMember((int) $value)) {
                        $fail('The selected assignee is not a member of this project.');
                    }
                },
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', 'Tasks cannot be edited in an archived project.');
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
