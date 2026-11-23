<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update of the caller's own preferences. Values are validated strictly
 * (JSON booleans and integers only) and unknown nested keys are rejected.
 */
class UpdatePreferencesRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'track_reminder'                        => ['required', 'array:enabled,first_reminder_minutes'],
            'track_reminder.enabled'                => ['sometimes', 'required', 'boolean:strict'],
            'track_reminder.first_reminder_minutes' => ['sometimes', 'required', 'integer:strict', 'between:1,120'],
        ];
    }
}
