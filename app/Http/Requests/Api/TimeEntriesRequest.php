<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class TimeEntriesRequest extends FormRequest
{
    private const int MAX_WINDOW_SECONDS = 3888000;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'from' => ['required', $instant],
            'to'   => ['required', $instant],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $window = $this->window();

            if ($window['to']->lessThanOrEqualTo($window['from'])) {
                $validator->errors()->add('to', __('The window must end after it starts.'));

                return;
            }

            if ($window['from']->diffInSeconds($window['to']) > self::MAX_WINDOW_SECONDS) {
                $validator->errors()->add('to', __('The window cannot span more than :days days.', ['days' => intdiv(self::MAX_WINDOW_SECONDS, 86400)]));
            }
        });
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} */
    public function window(): array
    {
        return [
            'from' => CarbonImmutable::parse($this->string('from')->toString()),
            'to'   => CarbonImmutable::parse($this->string('to')->toString()),
        ];
    }
}
