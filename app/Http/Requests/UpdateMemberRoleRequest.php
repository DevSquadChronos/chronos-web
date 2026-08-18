<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $targetUser */
        $targetUser = $this->route('user');

        $membership = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $targetUser->id)
            ->first();

        if ($membership === null) {
            return false;
        }

        return $this->user()->can('updateMemberRole', [$organization, $membership]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $userIsOwner = $this->user()->isOwnerOf($organization);

        $assignableRoleSlugs = $organization->run(
            fn() => Role::query()
                ->when(
                    !$userIsOwner,
                    fn($query) => $query->where('slug', '!=', DefaultOrganizationRoles::OWNER)
                )
                ->pluck('slug')
                ->all()
        );

        return [
            'role' => ['required', 'string', Rule::in($assignableRoleSlugs)],
        ];
    }
}
