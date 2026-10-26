<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Enums\AlertRecipient;
use App\Models\Alert;
use App\Models\Organization;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the de-duplicated user ids that should receive one alert's crossing
 * for a given member, honoring the alert's own recipients set.
 */
class ResolveAlertRecipients
{
    /** @return Collection<int, int> */
    public function handle(Alert $alert, int $memberId): Collection
    {
        /** @var Organization $organization */
        $organization = tenant();

        $recipients = collect();

        if ($alert->recipients->contains(AlertRecipient::Member)) {
            $recipients->push($memberId);
        }

        if ($alert->recipients->contains(AlertRecipient::Manager)) {
            $recipients = $recipients->merge($this->managers($alert, $organization, $memberId));
        }

        if ($alert->recipients->contains(AlertRecipient::Admin)) {
            $recipients = $recipients->merge($this->admins($organization));
        }

        return $recipients->map(fn(mixed $id) => (int) $id)->unique()->values();
    }

    /**
     * Managers (role slug `manager`) who share an in-scope project with the member.
     *
     * @return Collection<int, int>
     */
    private function managers(Alert $alert, Organization $organization, int $memberId): Collection
    {
        $memberProjectIds = DB::table('project_user')
            ->where('organization_id', $organization->id)
            ->where('user_id', $memberId)
            ->pluck('project_id');

        $scopedProjectIds = $alert->project_ids === []
            ? $memberProjectIds
            : $memberProjectIds->intersect($alert->project_ids);

        if ($scopedProjectIds->isEmpty()) {
            return collect();
        }

        /** @var Collection<int, int> $managerIds */
        $managerIds = DB::table('project_user')
            ->join('organization_user', 'organization_user.user_id', '=', 'project_user.user_id')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('project_user.organization_id', $organization->id)
            ->whereIn('project_user.project_id', $scopedProjectIds)
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::MANAGER)
            ->pluck('project_user.user_id');

        return $managerIds;
    }

    /**
     * Everyone with the `admin` role in the organization.
     *
     * @return Collection<int, int>
     */
    private function admins(Organization $organization): Collection
    {
        /** @var Collection<int, int> $adminIds */
        $adminIds = DB::table('organization_user')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::ADMIN)
            ->pluck('organization_user.user_id');

        return $adminIds;
    }
}
