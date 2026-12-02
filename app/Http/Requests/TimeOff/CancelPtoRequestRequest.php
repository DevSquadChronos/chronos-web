<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeOff;

use Illuminate\Foundation\Http\FormRequest;

class CancelPtoRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('cancel', $this->route('ptoRequest')) ?? false;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [];
    }
}
