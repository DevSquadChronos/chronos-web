<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Enums\Language;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Support\AlertQaMode;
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
            'name'                    => ['required', 'string', 'max:120'],
            'type'                    => ['required', Rule::enum(AlertType::class)],
            'every_hours'             => ['exclude_unless:type,' . AlertType::Hourly->value, 'required', Rule::in(AlertQaMode::enabled() ? AlertQaMode::everyHours() : AlertTriggerOptions::EVERY_HOURS)],
            'thresholds'              => ['exclude_unless:type,' . AlertType::Estimate->value, 'required', 'array', 'min:1'],
            'thresholds.*'            => ['integer', 'distinct', Rule::in(AlertQaMode::enabled() ? AlertQaMode::thresholds() : AlertTriggerOptions::THRESHOLDS)],
            'idle_percent'            => ['exclude_unless:type,' . AlertType::Idle->value, 'required', 'integer', Rule::in(AlertQaMode::enabled() ? AlertQaMode::idlePercents() : AlertTriggerOptions::IDLE_PERCENTS)],
            'idle_after_hours'        => ['exclude_unless:type,' . AlertType::Idle->value, 'required', Rule::in(AlertQaMode::enabled() ? AlertQaMode::idleAfterHours() : AlertTriggerOptions::IDLE_AFTER_HOURS)],
            'project_ids'             => ['present', 'array', 'max:500'],
            'project_ids.*'           => ['integer', 'distinct', Rule::in($this->allowedProjectIds())],
            'audience'                => ['required', Rule::enum(AlertAudience::class)],
            'role_ids'                => ['exclude_unless:audience,' . AlertAudience::Teams->value, 'required', 'array', 'min:1', 'max:500'],
            'role_ids.*'              => ['integer', 'distinct', $organization->exists('roles', 'id')],
            'member_ids'              => ['exclude_unless:audience,' . AlertAudience::People->value, 'required', 'array', 'min:1', 'max:500'],
            'member_ids.*'            => ['integer', 'distinct', $organization->exists('organization_user', 'user_id')->whereNull('deactivated_at')],
            'recipients'              => ['required', 'array', 'min:1'],
            'recipients.*'            => ['distinct', Rule::enum(AlertRecipient::class)],
            'message'                 => ['required', 'string', 'max:200'],
            'name_translations'       => ['nullable', 'array'],
            'name_translations.pt'    => ['nullable', 'string', 'max:120'],
            'name_translations.es'    => ['nullable', 'string', 'max:120'],
            'message_translations'    => ['nullable', 'array'],
            'message_translations.pt' => ['nullable', 'string', 'max:200'],
            'message_translations.es' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * Keeps only the Portuguese and Spanish variants that have text, so an alert without any stores none.
     */
    #[\Override]
    protected function prepareForValidation(): void
    {
        foreach (['name_translations', 'message_translations'] as $key) {
            if ($this->has($key)) {
                $this->merge([$key => $this->variants($key)]);
            }
        }
    }

    private function variants(string $key): mixed
    {
        $variants = $this->input($key);

        if (!is_array($variants)) {
            return $variants;
        }

        $filled = collect($variants)
            ->only([Language::Pt->value, Language::Es->value])
            ->map(fn(mixed $text) => is_string($text) ? trim($text) : $text)
            ->filter(fn(mixed $text) => $text !== '' && $text !== null)
            ->all();

        return $filled === [] ? null : $filled;
    }

    /** @return array<string, string> */
    #[\Override]
    public function messages(): array
    {
        return [
            'name.required'       => __('Give the alert a name.'),
            'thresholds.required' => __('Pick at least one threshold.'),
            'thresholds.min'      => __('Pick at least one threshold.'),
            'role_ids.required'   => __('Choose at least one team.'),
            'role_ids.min'        => __('Choose at least one team.'),
            'member_ids.required' => __('Choose at least one member.'),
            'member_ids.min'      => __('Choose at least one member.'),
            'message.required'    => __('Write the message people will see.'),
            'recipients.required' => __('Pick at least one recipient.'),
            'recipients.min'      => __('Pick at least one recipient.'),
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

        return Project::query()->active()->withoutCalendar()->pluck('id')
            ->merge($alert instanceof Alert ? $alert->project_ids : [])
            ->unique()
            ->values()
            ->all();
    }
}
