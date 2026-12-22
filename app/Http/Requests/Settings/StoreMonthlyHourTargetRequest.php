<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\TargetHourMode;
use App\Models\MonthlyHourTarget;
use App\Models\OrganizationUser;
use App\Support\TargetHours\WorkdaysInMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreMonthlyHourTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', MonthlyHourTarget::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $start    = CarbonImmutable::now($this->user()->resolvedTimezone())->startOfMonth();
        $months   = array_map(fn(int $index): string => $start->addMonths($index)->format('Y-m'), range(0, 11));
        $workdays = $this->workdays();

        return [
            'month'               => ['required', 'date_format:Y-m', Rule::in($months)],
            'mode'                => ['required', Rule::enum(TargetHourMode::class)],
            'per_workday_minutes' => ['required_if:mode,per_workday', 'prohibited_unless:mode,per_workday', 'integer', 'between:' . OrganizationUser::MIN_TARGET_MINUTES . ',' . OrganizationUser::MAX_TARGET_MINUTES, 'multiple_of:30'],
            'month_total_hours'   => ['required_if:mode,month_total', 'prohibited_unless:mode,month_total', 'integer', 'min:1', ...($workdays > 0 ? ['max:' . ($workdays * 24)] : [])],
            'note'                => ['nullable', 'string', 'max:80'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $workdays = $this->workdays();

        return [
            'month.required'                => __('Pick a month.'),
            'month_total_hours.required_if' => __('Enter the hours for the month.'),
            'month_total_hours.min'         => __('Enter the hours for the month.'),
            'month_total_hours.integer'     => __('Use whole hours.'),
            'month_total_hours.max'         => __('More than :hours won’t fit in :workdays workdays.', ['hours' => ($workdays * 24) . 'h', 'workdays' => $workdays]),
            'note.max'                      => __('Use 80 characters or fewer.'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $note = $this->input('note');

        if (is_string($note)) {
            $note = trim($note);
            $this->merge(['note' => $note === '' ? null : $note]);
        }
    }

    protected function monthKey(): mixed
    {
        return $this->input('month');
    }

    private function workdays(): int
    {
        $month = $this->monthKey();

        return is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1
            ? WorkdaysInMonth::count(CarbonImmutable::parse("{$month}-01"))
            : 0;
    }
}
