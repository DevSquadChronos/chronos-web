<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesMemberRoleUpdate;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRoleRequest extends FormRequest
{
    use AuthorizesMemberRoleUpdate;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $assignableRoleSlugs = Role::query()->whereNot('slug', DefaultOrganizationRoles::OWNER)->pluck('slug')->all();

        return [
            'role' => ['required', 'string', Rule::in($assignableRoleSlugs)],
        ];
    }
}
