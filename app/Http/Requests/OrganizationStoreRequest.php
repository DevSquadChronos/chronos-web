<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Concerns\OrganizationValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationStoreRequest extends FormRequest
{
    use OrganizationValidationRules;

    protected function prepareForValidation(): void
    {
        if (blank($this->input('timezone'))) {
            $this->merge(['timezone' => 'UTC']);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name'     => $this->organizationNameRules($this->user()),
            'timezone' => ['required', 'string', 'timezone'],
        ];
    }
}
