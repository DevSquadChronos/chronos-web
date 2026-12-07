<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard\Concerns;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Validator;

trait ResolvesDashboardWindow
{
    private const int MAX_RANGE_DAYS = 45;

    /** @return array<string, array<int, mixed>> */
    protected function dashboardWindowRules(): array
    {
        return [
            'period' => ['nullable', 'string'],
            'start'  => ['required_if:period,range', 'date_format:Y-m-d'],
            'end'    => ['required_if:period,range', 'date_format:Y-m-d', 'after_or_equal:start'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->period() !== DashboardPeriod::Range) {
                return;
            }

            $start = CarbonImmutable::parse($this->string('start')->toString());
            $end   = CarbonImmutable::parse($this->string('end')->toString());

            if ((int) $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end', __('The window cannot span more than :days days.', ['days' => self::MAX_RANGE_DAYS]));
            }

            if ($end->toDateString() > CarbonImmutable::now($this->timezone())->toDateString()) {
                $validator->errors()->add('end', __('The range cannot end in the future.'));
            }
        });
    }

    public function timezone(): string
    {
        /** @var User $user */
        $user = $this->user();

        return $user->resolvedTimezone();
    }

    public function period(): DashboardPeriod
    {
        return DashboardPeriod::tryFrom($this->string('period')->toString()) ?? DashboardPeriod::Today;
    }

    public function window(): DashboardWindowDTO
    {
        $timezone = $this->timezone();
        $period   = $this->period();
        $today    = CarbonImmutable::now($timezone)->startOfDay();

        [$startDate, $endDate] = match ($period) {
            DashboardPeriod::Today      => [$today->toDateString(), $today->toDateString()],
            DashboardPeriod::Yesterday  => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            DashboardPeriod::Past7Days  => [$today->subDays(6)->toDateString(), $today->toDateString()],
            DashboardPeriod::Past30Days => [$today->subDays(29)->toDateString(), $today->toDateString()],
            DashboardPeriod::ThisWeek   => [$today->startOfWeek(CarbonImmutable::MONDAY)->toDateString(), $today->toDateString()],
            DashboardPeriod::ThisMonth  => [$today->startOfMonth()->toDateString(), $today->toDateString()],
            DashboardPeriod::Range      => [$this->string('start')->toString(), $this->string('end')->toString()],
        };

        return DashboardWindowDTO::forDates($period, $startDate, $endDate, $timezone);
    }
}
