<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Concerns\OrganizationValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationStoreRequest extends FormRequest
{
    use OrganizationValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'     => $this->organizationNameRules($this->user()),
            'timezone' => ['nullable', 'string', 'timezone'],
        ];
    }

    /**
     * @return array{name: string, timezone: string}
     */
    public function organizationAttributes(): array
    {
        return [
            'name'     => $this->validated('name'),
            'timezone' => $this->validated('timezone') ?? 'UTC',
        ];
    }
}
