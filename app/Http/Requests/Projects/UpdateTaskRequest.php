<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ChecksActiveMembership;
use App\Models\Project;
use App\Models\Task;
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
            'title'          => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'assignee_ids'   => ['nullable', 'array'],
            'assignee_ids.*' => ['integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', 'Tasks cannot be edited in an archived project.');
            }

            $currentAssigneeIds = $this->task()->assigneeIds();

            foreach ((array) $this->input('assignee_ids', []) as $index => $assigneeId) {
                if (!is_numeric($assigneeId)) {
                    continue;
                }

                $assigneeId = (int) $assigneeId;

                if (in_array($assigneeId, $currentAssigneeIds, true)) {
                    continue;
                }

                $isMember = DB::table('project_user')
                    ->where('project_id', $this->project()->id)
                    ->where('user_id', $assigneeId)
                    ->exists();

                if (!$isMember || !$this->isActiveOrganizationMember($assigneeId)) {
                    $validator->errors()->add("assignee_ids.{$index}", 'The selected assignee is not a member of this project.');
                }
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
