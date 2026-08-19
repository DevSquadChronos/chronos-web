<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'name'        => ['required', 'string', 'max:255', Rule::unique('projects', 'name')->ignore($this->project())],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $description = $this->input('description');

        if (is_string($description) && trim($description) === '') {
            $this->merge(['description' => null]);
        }
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
