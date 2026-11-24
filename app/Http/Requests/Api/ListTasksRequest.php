<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use App\Models\Organization;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ListTasksRequest extends FormRequest
{
    private const int MAX_WINDOW_SECONDS = 172800;

    public function authorize(): bool
    {
        return $this->user()->can('view', $this->organization());
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'from' => ['nullable', 'required_with:to', $instant],
            'to'   => ['nullable', 'required_with:from', $instant, 'after:from'],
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

            if ($window['from']->diffInSeconds($window['to']) > self::MAX_WINDOW_SECONDS) {
                $validator->errors()->add('to', __('The window cannot span more than :hours hours.', ['hours' => intdiv(self::MAX_WINDOW_SECONDS, 3600)]));
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'from.required_with' => __('The window must report when it starts.'),
            'to.required_with'   => __('The window must report when it ends.'),
            'to.after'           => __('The window must end after it starts.'),
        ];
    }

    public function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');

        return $organization;
    }

    /** @return ?array{from: CarbonInterface, to: CarbonInterface} */
    public function trackedWindow(): ?array
    {
        $from = $this->date('from');
        $to   = $this->date('to');

        if (!$from instanceof CarbonInterface || !$to instanceof CarbonInterface) {
            return null;
        }

        return ['from' => $from, 'to' => $to];
    }

    /**
     * The caller's current calendar day in their own timezone.
     */
    public function today(): string
    {
        return CarbonImmutable::now($this->user()->resolvedTimezone())->toDateString();
    }
}
