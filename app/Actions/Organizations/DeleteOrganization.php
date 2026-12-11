<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Stancl\Tenancy\Database\TenantScope;
use Throwable;

class DeleteOrganization
{
    public function handle(Organization $organization, User $actor): ?Organization
    {
        if (blank($organization->slug)) {
            throw new LogicException("Organization [{$organization->id}] has no slug, so its storage prefix cannot be resolved.");
        }

        $screenshotDisks = Screenshot::query()
            ->withoutGlobalScope(TenantScope::class)
            ->withTrashed()
            ->where('organization_id', $organization->id)
            ->whereNotNull('disk')
            ->distinct()
            ->pluck('disk');

        $users = $organization->users()
            ->where('current_organization_id', $organization->id)
            ->with([
                'organizations' => fn(Relation $query) => $query
                    ->whereKeyNot($organization)
                    ->oldest('organizations.created_at'),
            ])
            ->get();

        $actorUser = $users->first(fn(User $user) => $user->is($actor));

        /** @var Organization|null $actorNextOrganization */
        $actorNextOrganization = $actorUser?->organizations->first();

        DB::transaction(function () use ($organization, $users, $screenshotDisks): void {
            foreach ($users as $user) {
                /** @var Organization|null $nextOrganization */
                $nextOrganization = $user->organizations->first();

                $user->update([
                    'current_organization_id' => $nextOrganization?->id,
                ]);
            }

            OrganizationUser::query()->where('organization_id', $organization->id)->delete();

            $organization->delete();

            DB::afterCommit(fn() => $this->deleteScreenshotFiles($organization, $screenshotDisks));
        });

        return $actorNextOrganization;
    }

    /**
     * Screenshots live under the organization's slug on each disk they were stored on.
     *
     * @param  Collection<int, string>  $disks
     */
    private function deleteScreenshotFiles(Organization $organization, Collection $disks): void
    {
        foreach ($disks as $disk) {
            try {
                Storage::disk($disk)->deleteDirectory($organization->slug);
            } catch (Throwable $exception) {
                Log::error('Could not delete the screenshot files of a deleted organization.', [
                    'organization_id' => $organization->id,
                    'slug'            => $organization->slug,
                    'disk'            => $disk,
                    'exception'       => $exception->getMessage(),
                ]);
            }
        }
    }
}
