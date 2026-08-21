<?php

declare(strict_types = 1);

namespace App\Http\Requests\Projects;

use App\Models\Project;
use App\Support\JiraApi;
use Illuminate\Foundation\Http\FormRequest;

class StoreJiraApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('manageIntegrations', $this->project());
    }

    /** Users paste `https://acme.atlassian.net/` as often as `acme.atlassian.net`. */
    protected function prepareForValidation(): void
    {
        $site = $this->input('site');

        if (is_string($site)) {
            $this->merge(['site' => JiraApi::siteHost($site)]);
        }

        $projectKey = $this->input('project_key');

        if (is_string($projectKey)) {
            $this->merge(['project_key' => mb_strtoupper(trim($projectKey))]);
        }
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'site'        => ['required', 'string', 'max:255', 'regex:/^[a-z0-9.-]+\.[a-z]{2,}$/'],
            'email'       => ['required', 'string', 'email', 'max:255'],
            'api_token'   => ['required', 'string', 'max:1000'],
            'project_key' => ['required', 'string', 'max:255', 'regex:/^[A-Z][A-Z0-9_]*$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'site.regex'        => 'Enter the Jira site host, for example acme.atlassian.net.',
            'project_key.regex' => 'A Jira project key starts with a letter and uses only letters, numbers and underscores.',
        ];
    }

    private function project(): Project
    {
        /** @var Project $project */
        $project = $this->route('project');

        return $project;
    }
}
