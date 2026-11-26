<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Enums\Can;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationCreationUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can(Can::ManageOrganizationCreation);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'allow_organization_creation' => ['required', 'boolean'],
        ];
    }
}
