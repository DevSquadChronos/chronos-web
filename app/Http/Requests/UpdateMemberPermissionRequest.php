<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Enums\OrganizationPermission;
use App\Http\Requests\Concerns\AuthorizesMemberRoleUpdate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberPermissionRequest extends FormRequest
{
    use AuthorizesMemberRoleUpdate;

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
