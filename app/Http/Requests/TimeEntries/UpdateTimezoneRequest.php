<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries;

use Illuminate\Foundation\Http\FormRequest;

class UpdateTimezoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'timezone' => ['required', 'timezone'],
        ];
    }
}
