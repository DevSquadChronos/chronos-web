<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Concerns\OrganizationValidationRules;
use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationUpdateRequest extends FormRequest
{
    use OrganizationValidationRules;

    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $this->user()->can('update', $organization);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name' => $this->organizationNameRules($this->user(), $organization),
        ];
    }
}
