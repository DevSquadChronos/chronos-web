<?php

declare(strict_types = 1);

namespace App\Http\Requests\Alerts;

use App\Enums\AlertAudience;
use App\Enums\AlertRecipient;
use App\Enums\AlertType;
use App\Models\Alert;
use App\Support\AlertTriggerOptions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SummaryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Alert::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'type'             => ['required', Rule::enum(AlertType::class)],
            'every_hours'      => ['nullable', Rule::in(AlertTriggerOptions::EVERY_HOURS)],
            'thresholds'       => ['array'],
            'thresholds.*'     => ['integer', Rule::in(AlertTriggerOptions::THRESHOLDS)],
            'idle_percent'     => ['nullable', 'integer', Rule::in(AlertTriggerOptions::IDLE_PERCENTS)],
            'idle_after_hours' => ['nullable', Rule::in(AlertTriggerOptions::IDLE_AFTER_HOURS)],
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
