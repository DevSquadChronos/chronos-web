<?php

declare(strict_types = 1);

namespace App\Http\Requests\Api\External\Projects;

use App\Models\Organization;
use Illuminate\Foundation\Http\FormRequest;

class StoreProjectRequest extends FormRequest
{
    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'        => ['required', 'string', 'max:255', $organization->unique('projects', 'name')],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
