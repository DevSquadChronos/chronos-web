<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ShowScreencastsRequest extends FormRequest
{
    use ResolvesTimeSubject;

    private const int MAX_RANGE_DAYS = 45;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'member'      => ['nullable', 'integer', 'min:1'],
            'view'        => ['nullable', 'in:day,week,month,range'],
            'date'        => ['required_if:view,day', 'required_if:view,week', 'required_if:view,month', 'date_format:Y-m-d'],
            'range_start' => ['required_if:view,range', 'date_format:Y-m-d'],
            'range_end'   => ['required_if:view,range', 'date_format:Y-m-d', 'after_or_equal:range_start'],
            'tab'         => ['nullable', 'in:all,low_activity'],
            'from'        => ['nullable', 'date_format:H:i', 'required_with:to', 'prohibited_unless:view,day'],
            'to'          => ['nullable', 'date_format:H:i', 'required_with:from', 'prohibited_unless:view,day', 'after:from'],
        ];
    }

    /**
     * The time-of-day window inside a day view, e.g. a flagged period opened from the Activity baseline report.
     *
     * @return array{from: string, to: string}|null
     */
    public function timeWindow(): ?array
    {
        if ($this->view() !== 'day' || !$this->filled('from') || !$this->filled('to')) {
            return null;
        }

        return ['from' => $this->string('from')->toString(), 'to' => $this->string('to')->toString()];
    }

    /**
     * The captured_at bounds to list: the resolved range, narrowed to the time window when there is one.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function captureRange(string $timezone): array
    {
        $window = $this->timeWindow();

        if ($window === null) {
            return $this->resolvedRange($timezone);
        }

        $day = $this->anchorDate($timezone)->toDateString();

        return [
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day . ' ' . $window['from'] . ':00', $timezone)->utc(),
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day . ' ' . $window['to'] . ':00', $timezone)->utc(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->view() !== 'range') {
                return;
            }

            $start = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('range_start'));
            $end   = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('range_end'));

            if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('range_end', 'The window cannot span more than 45 days.');
            }
        });
    }

    protected function teamPermission(): OrganizationPermission
    {
        return OrganizationPermission::ViewTeamScreencasts;
    }

    public function timezone(): string
    {
        return $this->subjectMember()->resolvedTimezone();
    }

    public function view(): string
    {
        $view = $this->string('view')->toString();

        return in_array($view, ['day', 'week', 'month', 'range'], true) ? $view : 'day';
    }

    public function tab(): string
    {
        $tab = $this->string('tab')->toString();

        return in_array($tab, ['all', 'low_activity'], true) ? $tab : 'all';
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function resolvedRange(string $timezone): array
    {
        return match ($this->view()) {
            'range' => [
                CarbonImmutable::createFromFormat('Y-m-d H:i:s', $this->string('range_start') . ' 00:00:00', $timezone)->utc(),
                CarbonImmutable::createFromFormat('Y-m-d H:i:s', $this->string('range_end') . ' 00:00:00', $timezone)->addDay()->utc(),
            ],
            'week' => [
                $this->anchorDate($timezone)->startOfWeek()->utc(),
                $this->anchorDate($timezone)->endOfWeek()->addSecond()->utc(),
            ],
            'month' => [
                $this->anchorDate($timezone)->startOfMonth()->utc(),
                $this->anchorDate($timezone)->endOfMonth()->addSecond()->utc(),
            ],
            default => [
                $this->anchorDate($timezone)->utc(),
                $this->anchorDate($timezone)->addDay()->utc(),
            ],
        };
    }

    private function anchorDate(string $timezone): CarbonImmutable
    {
        $date = $this->string('date')->toString();

        if ($date === '') {
            return CarbonImmutable::now($timezone)->startOfDay();
        }

        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $date . ' 00:00:00', $timezone);
    }
}
