<?php

declare(strict_types = 1);

namespace App\Http\Requests\Reports;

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

    public const int MAX_RANGE_DAYS = 31;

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
            'period'    => ['nullable', Rule::enum(ReportPeriod::class)],
            'start'     => ['nullable', 'required_with:end', 'date_format:Y-m-d', 'before_or_equal:end'],
            'end'       => ['nullable', 'required_with:start', 'date_format:Y-m-d', 'before_or_equal:' . CarbonImmutable::now($this->timezone())->toDateString()],
            'tab'       => ['nullable', Rule::enum(ReportTab::class)],
            'team'      => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'team.*'    => ['string'],
            'person'    => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'person.*'  => ['integer', 'min:1'],
            'project'   => ['array', 'max:' . self::MAX_FILTER_VALUES],
            'project.*' => ['integer', 'min:1'],
        ];
    }

    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $range = $validator->errors()->hasAny(['start', 'end']) ? null : $this->customRange();

                if ($range !== null && CarbonImmutable::parse($range[0])->diffInDays(CarbonImmutable::parse($range[1])) >= self::MAX_RANGE_DAYS) {
                    $validator->errors()->add('end', 'Pick a range of ' . self::MAX_RANGE_DAYS . ' days or fewer.');
                }
            },
        ];
    }

    /** @return ?array{0: string, 1: string} */
    public function customRange(): ?array
    {
        $start = $this->input('start');
        $end   = $this->input('end');

        return is_string($start) && is_string($end) ? [$start, $end] : null;
    }

    public function period(): ReportPeriod
    {
        return $this->enum('period', ReportPeriod::class) ?? ReportPeriod::default();
    }

    public function tab(): ReportTab
    {
        return $this->enum('tab', ReportTab::class) ?? ReportTab::default();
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
