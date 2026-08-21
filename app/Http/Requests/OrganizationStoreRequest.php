<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Rules\UniqueOrganizationNameForOwner;
use Illuminate\Foundation\Http\FormRequest;

class OrganizationStoreRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255', new UniqueOrganizationNameForOwner($this->user())],
        ];
    }
}
