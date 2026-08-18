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
use Illuminate\Validation\Validator;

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

        $assignableRoleSlugs = $organization->run(
            fn() => Role::query()->pluck('slug')->all()
        );

        return [
            'role' => ['required', 'string', Rule::in($assignableRoleSlugs)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $newRole = $this->input('role');

            if ($newRole === DefaultOrganizationRoles::OWNER) {
                return;
            }

            /** @var Organization $organization */
            $organization = tenant();

            /** @var User $targetUser */
            $targetUser = $this->route('user');

            $membership = OrganizationUser::query()
                ->where('organization_id', $organization->id)
                ->where('user_id', $targetUser->id)
                ->first();

            if ($membership === null || $membership->role !== DefaultOrganizationRoles::OWNER) {
                return;
            }

            $ownerCount = OrganizationUser::query()
                ->where('organization_id', $organization->id)
                ->where('role', DefaultOrganizationRoles::OWNER)
                ->count();

            if ($ownerCount === 1) {
                $validator->errors()->add('role', 'The organization must have at least one Owner.');
            }
        });
    }
}
