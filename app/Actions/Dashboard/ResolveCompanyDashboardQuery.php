<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class ResolveCompanyDashboardQuery
{
    public function handle(Organization $organization, CompanyDashboardRequest $request): CompanyDashboardQueryDTO
    {
        $window   = $request->window();
        $roleSlug = $request->roleSlug();

        /** @var list<int> $userIds */
        $userIds = OrganizationUser::query()
            ->inOrganization($organization)
            ->when(!is_null($roleSlug), fn(Builder $query) => $query
                ->withRoleSlug($roleSlug)
                ->where('roles.organization_id', $organization->id))
            ->orderBy('organization_user.user_id')
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all();

        /** @var User $viewer */
        $viewer = $request->user();

        if (is_null($roleSlug)) {
            $userIds = $this->withFormerMembers($organization, $userIds, $window->previous()->from, $window->to);
        }

        return new CompanyDashboardQueryDTO(
            organization: $organization,
            window: $window,
            previous: $window->previous(),
            roleSlug: $roleSlug,
            userIds: $userIds,
            viewer: $viewer,
        );
    }

    /**
     * @param list<int> $memberIds
     *
     * @return list<int>
     */
    private function withFormerMembers(Organization $organization, array $memberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $format = new TimeEntry()->getDateFormat();

        /** @var list<int> $trackedIds */
        $trackedIds = TimeEntry::query()
            ->where('organization_id', $organization->id)
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format))
            ->distinct()
            ->pluck('user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all();

        $userIds = array_values(array_unique([...$memberIds, ...$trackedIds]));
        sort($userIds);

        return $userIds;
    }
}
