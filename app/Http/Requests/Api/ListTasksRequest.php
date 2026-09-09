<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Support\Iso8601;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class ListTasksRequest extends FormRequest
{
    private const int MAX_WINDOW_SECONDS = 172800;

    public function authorize(): bool
    {
        abort_unless($this->user()->can('view', $this->organization()), 404);

        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = Iso8601::instantRule();

        return [
            'from' => ['nullable', 'required_with:to', $instant],
            'to'   => ['nullable', 'required_with:from', $instant],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $window = $this->trackedWindow();

            if ($window === null) {
                return;
            }

            if ($window['to']->lessThanOrEqualTo($window['from'])) {
                $validator->errors()->add('to', 'The window must end after it starts.');

                return;
            }

            if ($window['from']->diffInSeconds($window['to']) > self::MAX_WINDOW_SECONDS) {
                $validator->errors()->add('to', 'The window cannot span more than 48 hours.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from.required_with' => 'The window must report when it starts.',
            'to.required_with'   => 'The window must report when it ends.',
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /** @return ?array{from: Carbon, to: Carbon} */
    public function trackedWindow(): ?array
    {
        $from = $this->input('from');
        $to   = $this->input('to');

        if ($from === null || $to === null) {
            return null;
        }

        return [
            'from' => Carbon::parse((string) $from),
            'to'   => Carbon::parse((string) $to),
        ];
    }
}
