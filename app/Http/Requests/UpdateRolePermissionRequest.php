<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateRolePermissionRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Role $role */
        $role = $this->route('role');

        return $this->user()->can('update', $role);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'permission' => ['required', Rule::enum(OrganizationPermission::class)],
            'granted'    => ['required', 'boolean'],
        ];
    }
}
