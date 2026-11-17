<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\TargetHourMode;
use App\Models\Organization;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMonthlyHourTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('view', $organization);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $workdays = $this->workdays();

        return [
            'month'               => ['prohibited'],
            'mode'                => ['required', Rule::enum(TargetHourMode::class)],
            'per_workday_minutes' => ['required_if:mode,per_workday', 'prohibited_unless:mode,per_workday', 'integer', 'between:60,720', 'multiple_of:30'],
            'month_total_hours'   => ['required_if:mode,month_total', 'prohibited_unless:mode,month_total', 'integer', 'min:1', 'max:' . ($workdays * 24)],
            'note'                => ['nullable', 'string', 'max:80'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $workdays = $this->workdays();

        return [
            'month_total_hours.required_if' => 'Enter the hours for the month.',
            'month_total_hours.min'         => 'Enter the hours for the month.',
            'month_total_hours.integer'     => 'Use whole hours.',
            'month_total_hours.max'         => sprintf('More than %dh won’t fit in %d workdays.', $workdays * 24, $workdays),
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('note'))) {
            $note = trim($this->input('note'));
            $this->merge(['note' => $note === '' ? null : $note]);
        }
    }

    private function workdays(): int
    {
        $month = $this->route('month');

        return is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? WorkdaysInMonth::count(CarbonImmutable::parse("{$month}-01"))
            : 0;
    }
}
