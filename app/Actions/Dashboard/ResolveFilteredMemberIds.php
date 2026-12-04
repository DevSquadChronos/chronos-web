<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\AdminDashboardQueryDTO;
use Illuminate\Support\Facades\DB;

readonly class ResolveFilteredMemberIds
{
    public function __construct(private ResolveRoleMemberIds $resolveRoleMemberIds) {}

    /**
     * Null means no member filter applies, so every member of the organization counts.
     *
     * @return ?array<int, int>
     */
    public function handle(AdminDashboardQueryDTO $query): ?array
    {
        $ids = $query->visibleUserIds;

        if ($query->roleSlugs) {
            $roleMemberIds = $this->resolveRoleMemberIds->handle($query->roleSlugs);
            $ids           = is_null($ids) ? $roleMemberIds : array_intersect($ids, $roleMemberIds);
        }

        if ($query->projectIds) {
            $projectMemberIds = $this->idsForProjects($query->projectIds);
            $ids              = is_null($ids) ? $projectMemberIds : array_intersect($ids, $projectMemberIds);
        }

        return is_null($ids) ? null : array_values($ids);
    }

    /**
     * @param array<int, int> $projectIds
     * @return array<int, int>
     */
    private function idsForProjects(array $projectIds): array
    {
        /** @var array<int, int> */
        return DB::table('project_user')
            ->where('organization_id', tenant()?->getTenantKey())
            ->whereIn('project_id', $projectIds)
            ->distinct()
            ->pluck('user_id')
            ->all();
    }
}
