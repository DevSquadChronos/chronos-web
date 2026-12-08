<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Http\Requests\Concerns\ValidatesAlertTriggerOptions;
use App\Models\Alert;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The alert sheet's draft, which may still be incomplete. Ids outside the organization need no check:
 * the summary only counts the organization's own projects, roles and members.
 */
class SummaryRequest extends FormRequest
{
    use ValidatesAlertTriggerOptions;

    public function authorize(): bool
    {
        return $this->user()->can('create', Alert::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type'             => ['required', Rule::enum(AlertType::class)],
            'every_hours'      => ['nullable', Rule::in($this->allowedEveryHours())],
            'thresholds'       => ['array'],
            'thresholds.*'     => ['integer', Rule::in($this->allowedThresholds())],
            'idle_percent'     => ['nullable', 'integer', Rule::in($this->allowedIdlePercents())],
            'idle_after_hours' => ['nullable', Rule::in($this->allowedIdleAfterHours())],
            'project_ids'      => ['array', 'max:500'],
            'project_ids.*'    => ['integer'],
            'audience'         => ['required', Rule::enum(AlertAudience::class)],
            'role_ids'         => ['array', 'max:500'],
            'role_ids.*'       => ['integer'],
            'member_ids'       => ['array', 'max:500'],
            'member_ids.*'     => ['integer'],
            'recipients'       => ['array'],
            'recipients.*'     => [Rule::enum(AlertRecipient::class)],
        ];
    }
}
