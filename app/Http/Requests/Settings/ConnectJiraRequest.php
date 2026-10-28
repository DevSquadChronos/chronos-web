<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\JiraConnection;
use App\Models\Organization;
use App\Services\Jira\Support\JiraSite;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ConnectJiraRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('manageIntegrations', $organization);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'site' => ['required', 'string', 'max:255', 'regex:/^[a-z0-9-]+\.atlassian\.net$/'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'site.required' => __('Enter your Jira site.'),
            'site.regex'    => __('Use the full address, like yourcompany.atlassian.net.'),
        ];
    }

    /** @return array<int, Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (JiraConnection::query()->exists()) {
                    $validator->errors()->add('site', __('Jira is already connected.'));
                }
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $site = $this->input('site');

        if (is_string($site)) {
            $this->merge(['site' => JiraSite::host($site)]);
        }
    }
}
