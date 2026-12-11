<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Enums\ScreencastTab;
use App\Enums\ScreencastView;
use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShowScreencastsRequest extends FormRequest
{
    use ResolvesTimeSubject;

    private const int MAX_RANGE_DAYS = 45;

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $day   = ScreencastView::Day->value;
        $week  = ScreencastView::Week->value;
        $month = ScreencastView::Month->value;
        $range = ScreencastView::Range->value;

        return [
            'member'      => ['nullable', 'integer', 'min:1'],
            'view'        => ['nullable', Rule::enum(ScreencastView::class)],
            'date'        => ["required_if:view,$day", "required_if:view,$week", "required_if:view,$month", 'date_format:Y-m-d'],
            'range_start' => ["required_if:view,$range", 'date_format:Y-m-d'],
            'range_end'   => ["required_if:view,$range", 'date_format:Y-m-d', 'after_or_equal:range_start'],
            'tab'         => ['nullable', Rule::enum(ScreencastTab::class)],
            'from'        => ['nullable', 'date_format:H:i', 'required_with:to', "prohibited_unless:view,$day"],
            'to'          => ['nullable', 'date_format:H:i', 'required_with:from', "prohibited_unless:view,$day", 'after:from'],
            'offset'      => ['nullable', 'regex:/^[+-](0\d|1[0-4]):[0-5]\d$/', "prohibited_unless:view,$day"],
        ];
    }

    /** @return array{from: string, to: string, offset?: string}|null */
    public function timeWindow(): ?array
    {
        if ($this->view() !== ScreencastView::Day || !$this->filled('from') || !$this->filled('to')) {
            return null;
        }

        return [
            'from' => $this->string('from')->toString(),
            'to'   => $this->string('to')->toString(),
            ...$this->filled('offset') ? ['offset' => $this->string('offset')->toString()] : [],
        ];
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function captureRange(string $timezone): array
    {
        $window = $this->timeWindow();

        if (is_null($window)) {
            return $this->resolvedRange($timezone);
        }

        $day  = $this->anchorDate($timezone)->toDateString();
        $zone = $window['offset'] ?? $timezone;

        return [
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day . ' ' . $window['from'] . ':00', $zone)->utc(),
            CarbonImmutable::createFromFormat('Y-m-d H:i:s', $day . ' ' . $window['to'] . ':00', $zone)->utc(),
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->view() !== ScreencastView::Range) {
                return;
            }

            $start = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('range_start'));
            $end   = CarbonImmutable::createFromFormat('Y-m-d', (string) $this->string('range_end'));

            if ($start->diffInDays($end) > self::MAX_RANGE_DAYS) {
                $validator->errors()->add('range_end', __('The window cannot span more than :days days.', ['days' => self::MAX_RANGE_DAYS]));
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

    public function view(): ScreencastView
    {
        return ScreencastView::tryFrom($this->string('view')->toString()) ?? ScreencastView::Day;
    }

    public function tab(): ScreencastTab
    {
        return ScreencastTab::tryFrom($this->string('tab')->toString()) ?? ScreencastTab::All;
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function resolvedRange(string $timezone): array
    {
        return match ($this->view()) {
            ScreencastView::Range => [
                CarbonImmutable::createFromFormat('Y-m-d H:i:s', $this->string('range_start') . ' 00:00:00', $timezone)->utc(),
                CarbonImmutable::createFromFormat('Y-m-d H:i:s', $this->string('range_end') . ' 00:00:00', $timezone)->addDay()->utc(),
            ],
            ScreencastView::Week => [
                $this->anchorDate($timezone)->startOfWeek()->utc(),
                $this->anchorDate($timezone)->endOfWeek()->addSecond()->utc(),
            ],
            ScreencastView::Month => [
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
