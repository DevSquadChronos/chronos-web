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
            'name' => $this->organizationNameRules($this->user()),
        ];
    }
}
