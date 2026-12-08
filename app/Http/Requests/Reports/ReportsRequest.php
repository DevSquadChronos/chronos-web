<?php

declare(strict_types = 1);

namespace App\Http\Requests\Reports;

use App\Enums\EstimateGroup;
use App\Enums\ReportPeriod;
use App\Enums\ReportTab;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReportsRequest extends FormRequest
{
    private const int MAX_FILTER_VALUES = 200;

    private const int MAX_RANGE_DAYS = 45;

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('viewReports', $organization);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'team'    => $this->normalizeToArray($this->input('team')),
            'person'  => $this->normalizeToArray($this->input('person')),
            'project' => $this->normalizeToArray($this->input('project')),
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'period'         => ['nullable', Rule::enum(ReportPeriod::class)],
            'start'          => ['required_if:period,range', 'nullable', 'date_format:Y-m-d'],
            'end'            => ['required_if:period,range', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'tab'            => ['nullable', Rule::enum(ReportTab::class)],
            'estimate_group' => ['nullable', Rule::enum(EstimateGroup::class)],
            'team'           => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'team.*'         => ['string'],
            'person'         => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'person.*'       => ['integer', 'min:1'],
            'project'        => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'project.*'      => ['integer', 'min:1'],
            'log_page'       => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->period() !== ReportPeriod::Range) {
                return;
            }

            $start = CarbonImmutable::parse($this->string('start')->toString());
            $end   = CarbonImmutable::parse($this->string('end')->toString());

            if ((int) $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end', __('The window cannot span more than :days days.', ['days' => self::MAX_RANGE_DAYS]));
            }

            if ($start->toDateString() > CarbonImmutable::now($this->timezone())->toDateString()) {
                $validator->errors()->add('start', __('The range cannot start in the future.'));
            }
        });
    }

    public function period(): ReportPeriod
    {
        return $this->enum('period', ReportPeriod::class) ?? ReportPeriod::default();
    }

    public function tab(): ReportTab
    {
        return $this->enum('tab', ReportTab::class) ?? ReportTab::default();
    }

    public function estimateGroup(): EstimateGroup
    {
        return $this->enum('estimate_group', EstimateGroup::class) ?? EstimateGroup::default();
    }

    public function rangeStart(): ?string
    {
        return $this->string('start')->toString() ?: null;
    }

    public function rangeEnd(): ?string
    {
        return $this->string('end')->toString() ?: null;
    }

    public function timezone(): string
    {
        /** @var User $user */
        $user = $this->user();

        return $user->resolvedTimezone();
    }

    /** @return array<int, string> */
    public function teamSlugs(): array
    {
        /** @var array<int, string> */
        return $this->validated('team');
    }

    /** @return array<int, int> */
    public function personIds(): array
    {
        return $this->integerList('person');
    }

    /** @return array<int, int> */
    public function projectIds(): array
    {
        return $this->integerList('project');
    }

    /** @return array<int, mixed> */
    private function normalizeToArray(mixed $value): array
    {
        if ($value === null) {
            return [];
        }

        return is_array($value) ? $value : [$value];
    }

    /** @return array<int, int> */
    private function integerList(string $key): array
    {
        /** @var array<int, int|string> $values */
        $values = $this->validated($key);

        return array_values(array_map(fn(int | string $value) => (int) $value, $values));
    }
}
