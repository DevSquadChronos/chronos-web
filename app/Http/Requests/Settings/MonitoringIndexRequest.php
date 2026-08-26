<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use Illuminate\Foundation\Http\FormRequest;

class MonitoringIndexRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'membersSearch' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array{search: ?string}
     */
    public function membersFilters(): array
    {
        return [
            'search' => $this->validated('membersSearch'),
        ];
    }
}
