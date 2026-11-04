<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;

class UpdateJiraRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageIntegrations', $this->project());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'hours_per_point' => ['nullable', 'numeric', 'min:0.01', 'max:1000'],
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
