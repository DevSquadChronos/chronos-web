<?php

declare(strict_types = 1);

namespace App\Http\Requests\Settings;

use App\Models\Organization;
use App\Rules\UniqueOrganizationNameForOwner;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationUpdateRequest extends FormRequest
{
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
            'name' => [
                'required',
                'string',
                'max:255',
                new UniqueOrganizationNameForOwner($this->user(), $organization),
            ],
        ];
    }
}
