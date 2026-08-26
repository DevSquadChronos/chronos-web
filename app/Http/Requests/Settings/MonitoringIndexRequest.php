<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\MonitoringSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MonitoringIndexRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'membersSearch' => ['nullable', 'string'],
            'section'       => ['nullable', Rule::enum(MonitoringSection::class)],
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

    public function section(): MonitoringSection
    {
        return MonitoringSection::tryFrom((string) $this->validated('section'))
            ?? MonitoringSection::Organization;
    }
}
