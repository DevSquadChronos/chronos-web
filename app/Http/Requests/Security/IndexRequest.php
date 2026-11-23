<?php

declare(strict_types = 1);

namespace App\Http\Requests\Security;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Security\SecurityFiltersDTO;
use App\Enums\DashboardPeriod;
use App\Enums\SecurityEventStatus;
use App\Enums\SecurityEventType;
use App\Enums\SecurityPeriod;
use App\Enums\SecuritySortColumn;
use App\Enums\SortDirection;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class IndexRequest extends FormRequest
{
    private const int MAX_RANGE_DAYS = 45;

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', SuspiciousActivityEvent::class);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'period'    => ['nullable', Rule::enum(SecurityPeriod::class)],
            'start'     => ['required_if:period,range', 'nullable', 'date_format:Y-m-d'],
            'end'       => ['required_if:period,range', 'nullable', 'date_format:Y-m-d', 'after_or_equal:start'],
            'type'      => ['nullable', 'string', 'max:20'],
            'person'    => ['nullable', 'integer', 'min:1'],
            'status'    => ['nullable', 'string', 'max:20'],
            'search'    => ['nullable', 'string', 'max:100'],
            'sort'      => ['nullable', 'string', 'max:20'],
            'direction' => ['nullable', Rule::enum(SortDirection::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->period() !== SecurityPeriod::Range) {
                return;
            }

            $start = CarbonImmutable::parse($this->string('start')->toString());
            $end   = CarbonImmutable::parse($this->string('end')->toString());

            if ((int) $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end', 'The range cannot span more than ' . self::MAX_RANGE_DAYS . ' days.');
            }

            if ($start->toDateString() > CarbonImmutable::now($this->timezone())->toDateString()) {
                $validator->errors()->add('start', 'The range cannot start in the future.');
            }
        });
    }

    /**
     * Unknown type, status or sort values fall back to the defaults instead of failing, like the alerts filters.
     */
    public function filters(): SecurityFiltersDTO
    {
        $search = trim($this->string('search')->toString());

        return new SecurityFiltersDTO(
            window: $this->window(),
            period: $this->period(),
            type: SecurityEventType::tryFrom($this->string('type')->toString()),
            personId: $this->filled('person') ? $this->integer('person') : null,
            status: SecurityEventStatus::tryFrom($this->string('status')->toString()),
            search: $search === '' ? null : $search,
            sort: SecuritySortColumn::tryFrom($this->string('sort')->toString()) ?? SecuritySortColumn::Time,
            direction: $this->enum('direction', SortDirection::class) ?? SortDirection::Desc,
        );
    }

    private function period(): SecurityPeriod
    {
        return $this->enum('period', SecurityPeriod::class) ?? SecurityPeriod::default();
    }

    private function window(): DashboardWindowDTO
    {
        $timezone = $this->timezone();
        $today    = CarbonImmutable::now($timezone);

        [$start, $end] = match ($this->period()) {
            SecurityPeriod::Last7Days  => [$today->subDays(6)->toDateString(), $today->toDateString()],
            SecurityPeriod::Last2Weeks => [$today->subDays(13)->toDateString(), $today->toDateString()],
            SecurityPeriod::ThisMonth  => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            SecurityPeriod::Range      => [$this->string('start')->toString(), $this->string('end')->toString()],
        };

        return DashboardWindowDTO::forDates(DashboardPeriod::Range, $start, $end, $timezone);
    }

    private function timezone(): string
    {
        /** @var User $user */
        $user = $this->user();

        return $user->resolvedTimezone();
    }
}
