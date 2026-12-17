<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff;

use App\Http\Requests\TimeOff\Concerns\ExplainsStalePtoRequest;
use Illuminate\Foundation\Http\FormRequest;

class DeclinePtoRequestRequest extends FormRequest
{
    use ExplainsStalePtoRequest;

    public function authorize(): bool
    {
        return $this->user()?->can('decline', $this->route('ptoRequest')) ?? false;
    }

    protected function anyStatusAbility(): string
    {
        return 'decideAnyStatus';
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['reason' => __('reason')];
    }

    public function reason(): ?string
    {
        /** @var ?string $reason */
        $reason = $this->validated('reason');

        return $reason;
    }
}
