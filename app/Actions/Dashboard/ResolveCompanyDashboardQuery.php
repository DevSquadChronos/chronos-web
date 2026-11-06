<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ResolveCompanyDashboardQuery
{
    public function handle(Organization $organization, CompanyDashboardRequest $request): CompanyDashboardQueryDTO
    {
        $window   = $request->window();
        $roleSlug = $request->roleSlug();

        /** @var list<int> $userIds */
        $userIds = DB::table('organization_user')
            ->where('organization_user.organization_id', $organization->id)
            ->when($roleSlug !== null, fn($query) => $query
                ->join('roles', 'roles.id', '=', 'organization_user.role_id')
                ->where('roles.organization_id', $organization->id)
                ->where('roles.slug', $roleSlug))
            ->orderBy('organization_user.user_id')
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all();

        if ($roleSlug === null) {
            $userIds = $this->withFormerMembers($organization, $userIds, $window->previous()->from, $window->to);
        }

        return new CompanyDashboardQueryDTO(
            organization: $organization,
            window: $window,
            previous: $window->previous(),
            roleSlug: $roleSlug,
            userIds: $userIds,
        );
    }

    /**
     * People removed from the organization still count in company totals.
     *
     * @param list<int> $memberIds
     *
     * @return list<int>
     */
    private function withFormerMembers(Organization $organization, array $memberIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $format = new TimeEntry()->getDateFormat();

        /** @var list<int> $trackedIds */
        $trackedIds = DB::table('time_entries')
            ->where('organization_id', $organization->id)
            ->whereNull('deleted_at')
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
