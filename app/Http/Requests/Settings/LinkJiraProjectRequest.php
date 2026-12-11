<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class LinkJiraProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('manageIntegrations', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'project_id' => ['nullable', 'integer', $organization->exists('projects', 'id')->where('is_calendar', false)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'project_id.exists' => __('Pick a Chronos project from this workspace.'),
        ];
    }

    public function project(): ?Project
    {
        return $this->validated('project_id') === null ? null : Project::query()->find($this->integer('project_id'));
    }
}
