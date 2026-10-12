<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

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

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            /** @var Role $role */
            $role = $this->route('role');

            $permission = $this->enum('permission', OrganizationPermission::class);
            $locked     = $this->boolean('granted')
                ? DefaultOrganizationRoles::blockedPermissions($role->slug)
                : DefaultOrganizationRoles::requiredPermissions($role->slug);

            if (in_array($permission, $locked, true)) {
                $validator->errors()->add('permission', __('Owners and workspace admins always see the admin dashboard, and only that one.'));
            }
        });
    }
}
