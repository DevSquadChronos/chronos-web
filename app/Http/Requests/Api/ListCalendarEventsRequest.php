<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Rules\Iso8601Instant;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListCalendarEventsRequest extends FormRequest
{
    private const int MAX_WINDOW_SECONDS = 180000;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'from' => ['required', $instant],
            'to'   => ['required', $instant, 'after:from'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $window = $this->window();

            if ($window['from']->diffInSeconds($window['to']) > self::MAX_WINDOW_SECONDS) {
                $validator->errors()->add('to', __('The window cannot span more than :hours hours.', ['hours' => intdiv(self::MAX_WINDOW_SECONDS, 3600)]));
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from.required' => __('The window must report when it starts.'),
            'to.required'   => __('The window must report when it ends.'),
            'to.after'      => __('The window must end after it starts.'),
        ];
    }

    /** @return array{from: CarbonInterface, to: CarbonInterface} */
    public function window(): array
    {
        /** @var CarbonInterface $from */
        $from = $this->date('from');

        /** @var CarbonInterface $to */
        $to = $this->date('to');

        return ['from' => $from, 'to' => $to];
    }
}
