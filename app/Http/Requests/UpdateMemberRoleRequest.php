<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\AuthorizesMemberRoleUpdate;
use App\Models\Organization;
use App\Models\Role;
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
        /** @var Organization $organization */
        $organization = tenant();

        $assignableRoleSlugs = $organization->run(
            fn() => Role::query()->pluck('slug')->all()
        );

        return [
            'role' => ['required', 'string', Rule::in($assignableRoleSlugs)],
        ];
    }
}
