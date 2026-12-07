<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TimeSummaryRequest extends FormRequest
{
    private const int MAX_WINDOW_SECONDS = 3888000;

    /** @var array<int, string> */
    public const array KEYS = ['today', 'week', 'previous_week', 'month', 'previous_month'];

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'periods'        => ['required', 'array', 'min:1', 'max:' . count(self::KEYS)],
            'periods.*.key'  => ['required', Rule::in(self::KEYS)],
            'periods.*.from' => ['required', $instant],
            'periods.*.to'   => ['required', $instant],
            'with_activity'  => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $seen = [];

            foreach ($this->input('periods') as $index => $period) {
                if (in_array($period['key'], $seen, true)) {
                    $validator->errors()->add("periods.{$index}.key", __('Each period may be asked for once.'));

                    continue;
                }

                $seen[] = $period['key'];

                $from = CarbonImmutable::parse($period['from']);
                $to   = CarbonImmutable::parse($period['to']);

                if ($to->lessThanOrEqualTo($from)) {
                    $validator->errors()->add("periods.{$index}.to", __('The window must end after it starts.'));

                    continue;
                }

                if ($from->diffInSeconds($to) > self::MAX_WINDOW_SECONDS) {
                    $validator->errors()->add("periods.{$index}.to", __('The window cannot span more than :days days.', ['days' => intdiv(self::MAX_WINDOW_SECONDS, 86400)]));
                }
            }
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /** @return array<int, array{key: string, from: CarbonImmutable, to: CarbonImmutable}> */
    public function windows(): array
    {
        return array_map(
            fn(array $period): array => [
                'key'  => $period['key'],
                'from' => CarbonImmutable::parse($period['from']),
                'to'   => CarbonImmutable::parse($period['to']),
            ],
            $this->validated('periods'),
        );
    }
}
