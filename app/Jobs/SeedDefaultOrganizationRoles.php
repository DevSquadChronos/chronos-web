<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use App\Models\RolePermission;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\Tenant;

class SeedDefaultOrganizationRoles implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly Tenant $tenant) {}

    public function handle(): void
    {
        $organizationId = $this->tenant->getTenantKey();
        $definitions    = DefaultOrganizationRoles::definitions();
        $now            = now();

        DB::transaction(function () use ($organizationId, $definitions, $now): void {
            Role::withoutGlobalScopes()->upsert(
                collect($definitions)->map(fn(array $definition, string $slug): array => [
                    'organization_id' => $organizationId,
                    'slug'            => $slug,
                    'name'            => $definition['name'],
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ])->values()->all(),
                ['organization_id', 'slug'],
                ['slug'],
            );

            $roleIds = Role::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereIn('slug', array_keys($definitions))
                ->pluck('id', 'slug');

            RolePermission::query()->upsert(
                collect($definitions)->flatMap(
                    fn(array $definition, string $slug): array => array_map(fn(OrganizationPermission $permission): array => [
                        'role_id'    => $roleIds[$slug],
                        'permission' => $permission->value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], $definition['permissions'])
                )->all(),
                ['role_id', 'permission'],
                ['permission'],
            );
        });
    }
}
