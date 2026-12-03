<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Enums\AlertRecipient;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

    /** @return Collection<int, int> */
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

        /** @var Collection<int, int> */
        return OrganizationUser::query()
            ->inOrganization($organization)
            ->active()
            ->withRoleSlug(DefaultOrganizationRoles::MANAGER)
            ->join('project_user', 'project_user.user_id', '=', 'organization_user.user_id')
            ->where('project_user.organization_id', $organization->id)
            ->whereIn('project_user.project_id', $scopedProjectIds)
            ->pluck('project_user.user_id');
    }

    /** @return Collection<int, int> */
    private function admins(Organization $organization): Collection
    {
        /** @var Collection<int, int> */
        return OrganizationUser::query()
            ->inOrganization($organization)
            ->active()
            ->withRoleSlug(DefaultOrganizationRoles::ADMIN)
            ->pluck('organization_user.user_id');
    }
}
