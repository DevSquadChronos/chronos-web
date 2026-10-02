<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use App\Models\Screenshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

class ShowScreencastsRequest extends FormRequest
{
    use ResolvesTimeSubject;

    private const int MAX_RANGE_DAYS = 45;

    public function authorize(): bool
    {
        /** @var User $actor */
        $actor = $this->user();

        $requested = $this->requestedMemberId();

        return $requested === null
            || $requested === $actor->id
            || Gate::forUser($actor)->allows('viewTeam', Screenshot::class);
    }

    protected function failedAuthorization(): never
    {
        abort(404);
    }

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
