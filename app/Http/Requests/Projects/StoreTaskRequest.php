<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Http\Requests\Concerns\ChecksActiveMembership;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    use ChecksActiveMembership;

    public function authorize(): bool
    {
        return $this->user()->can('manageTasks', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'title'          => ['required', 'string', 'max:255'],
            'description'    => ['nullable', 'string', 'max:1000'],
            'assignee_ids'   => ['nullable', 'array'],
            'assignee_ids.*' => [
                'integer',
                $organization->exists('project_user', 'user_id')->where('project_id', $this->project()->id),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', 'Tasks cannot be added to an archived project.');
            }

            foreach ((array) $this->input('assignee_ids', []) as $index => $assigneeId) {
                if (!is_numeric($assigneeId) || $this->isActiveOrganizationMember((int) $assigneeId)) {
                    continue;
                }

                $validator->errors()->add("assignee_ids.{$index}", 'The selected assignee is not a member of this project.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'assignee_ids.*.exists' => 'The selected assignee is not a member of this project.',
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
