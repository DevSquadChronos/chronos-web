<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Role::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        return [
            'name'          => ['required', 'string', 'max:255', $organization->unique('roles', 'name')],
            'permissions'   => ['array'],
            'permissions.*' => ['distinct', Rule::enum(OrganizationPermission::class)],
        ];
    }
}
