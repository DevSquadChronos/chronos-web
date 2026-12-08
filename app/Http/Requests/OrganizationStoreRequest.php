<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Concerns\OrganizationValidationRules;
use App\Models\PlatformSetting;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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

    /**
     * Refuses creation while it is turned off platform-wide, so a form opened
     * before the switch changed still shows why nothing was created.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (!PlatformSetting::current()->allow_organization_creation) {
                $validator->errors()->add('name', __('Creating organizations is currently unavailable.'));
            }
        });
    }
}
