<?php

declare(strict_types = 1);

namespace App\Http\Requests;

use App\Features\ProductManagerReportingLine;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Rules\NoReportingCycle;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Laravel\Pennant\Feature;

class UpdateMemberReportsToRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $targetUser */
        $targetUser = $this->route('user');

        abort_unless(Feature::for($organization)->active(ProductManagerReportingLine::class), 404);

        $membership = OrganizationUser::query()->forMember($organization, $targetUser)->first();

        abort_if($membership === null, 404);

        abort_unless($membership->hasRole(DefaultOrganizationRoles::MANAGER), 404);

        return $this->user()->can('updateMemberReportsTo', [$organization, $membership]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $targetUser */
        $targetUser = $this->route('user');

        $managerUserIds = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->where('organization_user.user_id', '!=', $targetUser->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('roles.slug', DefaultOrganizationRoles::MANAGER)
            ->pluck('organization_user.user_id')
            ->all();

        return [
            'reports_to' => [
                'present',
                'nullable',
                'integer',
                Rule::in($managerUserIds),
                new NoReportingCycle($organization, $targetUser),
            ],
        ];
    }
}
