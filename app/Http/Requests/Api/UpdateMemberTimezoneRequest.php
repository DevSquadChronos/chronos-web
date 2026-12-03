<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Sets the caller's own timezone, or clears it with `null` to follow the organization's.
 */
class UpdateMemberTimezoneRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'timezone' => ['present', 'nullable', 'string', 'timezone'],
        ];
    }
}
