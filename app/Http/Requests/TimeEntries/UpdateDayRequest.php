<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use App\Http\Requests\TimeEntries\Concerns\ResolvesTimeSubject;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateDayRequest extends FormRequest
{
    use ResolvesTimeSubject;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'date'   => ['required', 'date_format:Y-m-d'],
            'member' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $today = CarbonImmutable::now($this->subjectMember()->resolvedTimezone())->toDateString();

            if ($this->string('date')->toString() > $today) {
                $validator->errors()->add('date', __('A day that has not happened yet cannot be opened.'));
            }
        });
    }
}
