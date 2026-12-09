<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff;

use App\Models\PtoRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePtoRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', [PtoRequest::class, tenant()]) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'dates'   => ['required', 'array', 'min:1', 'max:' . PtoRequest::MAX_PERIOD_DAYS],
            'dates.*' => ['required', 'date_format:Y-m-d', 'distinct'],
            'hours'   => [
                'nullable',
                'integer',
                'between:1,8',
                Rule::prohibitedIf(fn(): bool => count((array) $this->input('dates')) > 1),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['dates.*' => 'day'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['hours.prohibited' => __('Hours can only be set when requesting a single day.')];
    }

    public function hours(): ?float
    {
        $hours = $this->validated('hours');

        return $hours === null ? null : (float) $hours;
    }

    /** @return non-empty-list<string> */
    public function dates(): array
    {
        /** @var non-empty-list<string> $dates */
        $dates = array_values($this->validated('dates'));

        return $dates;
    }
}
