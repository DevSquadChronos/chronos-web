<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->project());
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
                Rule::exists('project_user', 'user_id')->where('project_id', $this->project()->id),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->project()->isArchived()) {
                $validator->errors()->add('title', 'Tasks cannot be added to an archived project.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'assigned_user_id.exists' => 'The selected assignee is not a member of this project.',
        ];
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'assigned_user_id'] as $key) {
            $value = $this->input($key);

            if (is_string($value) && trim($value) === '') {
                $this->merge([$key => null]);
            }
        }
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
