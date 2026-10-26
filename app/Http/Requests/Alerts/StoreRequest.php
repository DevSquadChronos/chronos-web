<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Support\AlertTriggerOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Alert::class);
    }

    /**
     * Fields the chosen type or audience doesn't use are excluded, so they are neither validated nor saved.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'             => ['required', 'string', 'max:120'],
            'type'             => ['required', Rule::enum(AlertType::class)],
            'every_hours'      => ['exclude_unless:type,' . AlertType::Hourly->value, 'required', Rule::in(AlertTriggerOptions::EVERY_HOURS)],
            'thresholds'       => ['exclude_unless:type,' . AlertType::Estimate->value, 'required', 'array', 'min:1'],
            'thresholds.*'     => ['integer', 'distinct', Rule::in(AlertTriggerOptions::THRESHOLDS)],
            'idle_percent'     => ['exclude_unless:type,' . AlertType::Idle->value, 'required', 'integer', Rule::in(AlertTriggerOptions::IDLE_PERCENTS)],
            'idle_after_hours' => ['exclude_unless:type,' . AlertType::Idle->value, 'required', Rule::in(AlertTriggerOptions::IDLE_AFTER_HOURS)],
            'project_ids'      => ['present', 'array', 'max:500'],
            'project_ids.*'    => ['integer', 'distinct', Rule::in($this->allowedProjectIds())],
            'audience'         => ['required', Rule::enum(AlertAudience::class)],
            'role_ids'         => ['exclude_unless:audience,' . AlertAudience::Teams->value, 'required', 'array', 'min:1', 'max:500'],
            'role_ids.*'       => ['integer', 'distinct', $organization->exists('roles', 'id')],
            'member_ids'       => ['exclude_unless:audience,' . AlertAudience::People->value, 'required', 'array', 'min:1', 'max:500'],
            'member_ids.*'     => ['integer', 'distinct', $organization->exists('organization_user', 'user_id')->whereNull('deactivated_at')],
            'recipients'       => ['required', 'array', 'min:1'],
            'recipients.*'     => ['distinct', Rule::enum(AlertRecipient::class)],
            'message'          => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * Active projects, plus any project the edited alert already has, so an archived pick isn't dropped on save.
     *
     * @return array<int, int>
     */
    protected function allowedProjectIds(): array
    {
        $alert = $this->route('alert');

        return Project::query()->active()->pluck('id')
            ->merge($alert instanceof Alert ? $alert->project_ids : [])
            ->unique()
            ->values()
            ->all();
    }
}
