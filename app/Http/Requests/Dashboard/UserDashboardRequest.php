<?php

declare(strict_types = 1);

namespace App\Http\Requests\Dashboard;

use App\DTO\Dashboard\UserDashboardWindowDTO;
use App\Enums\UserDashboardPeriod;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UserDashboardRequest extends FormRequest
{
    private const int MAX_RANGE_DAYS = 45;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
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
            if ($validator->errors()->isNotEmpty() || $this->period() !== UserDashboardPeriod::Range) {
                return;
            }

            $start = CarbonImmutable::parse($this->string('start')->toString());
            $end   = CarbonImmutable::parse($this->string('end')->toString());

            if ((int) $start->diffInDays($end) + 1 > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('end', 'The range cannot span more than 45 days.');
            }

            if ($end->toDateString() > CarbonImmutable::now($this->timezone())->toDateString()) {
                $validator->errors()->add('end', 'The range cannot end in the future.');
            }
        });
    }

    public function timezone(): string
    {
        /** @var User $user */
        $user = $this->user();

        return $user->resolvedTimezone();
    }

    public function period(): UserDashboardPeriod
    {
        return UserDashboardPeriod::tryFrom($this->string('period')->toString()) ?? UserDashboardPeriod::Today;
    }

    public function window(): UserDashboardWindowDTO
    {
        $timezone = $this->timezone();
        $period   = $this->period();
        $today    = CarbonImmutable::now($timezone)->startOfDay();

        [$startDate, $endDate] = match ($period) {
            UserDashboardPeriod::Today      => [$today->toDateString(), $today->toDateString()],
            UserDashboardPeriod::Yesterday  => [$today->subDay()->toDateString(), $today->subDay()->toDateString()],
            UserDashboardPeriod::Past7Days  => [$today->subDays(6)->toDateString(), $today->toDateString()],
            UserDashboardPeriod::Past30Days => [$today->subDays(29)->toDateString(), $today->toDateString()],
            UserDashboardPeriod::Range      => [$this->string('start')->toString(), $this->string('end')->toString()],
        };

        return UserDashboardWindowDTO::forDates($period, $startDate, $endDate, $timezone);
    }
}
