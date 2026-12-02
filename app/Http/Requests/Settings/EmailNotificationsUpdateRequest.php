<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class EmailNotificationsUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'weekly_team_summary_enabled' => ['required', 'boolean'],
        ];
    }
}
