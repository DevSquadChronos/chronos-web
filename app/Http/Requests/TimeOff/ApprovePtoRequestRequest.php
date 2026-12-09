<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff;

use App\Http\Requests\TimeOff\Concerns\ExplainsStalePtoRequest;
use Illuminate\Foundation\Http\FormRequest;

class ApprovePtoRequestRequest extends FormRequest
{
    use ExplainsStalePtoRequest;

    public function authorize(): bool
    {
        return $this->user()?->can('approve', $this->route('ptoRequest')) ?? false;
    }

    protected function anyStatusAbility(): string
    {
        return 'decideAnyStatus';
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
