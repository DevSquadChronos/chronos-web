<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Stancl\Tenancy\Contracts\TenantWithDatabase;

class SeedDefaultOrganizationRoles implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string, array{name: string, permissions: array<int, OrganizationPermission>}> */
    private const DEFAULT_ROLES = [
        'admin' => [
            'name'        => 'Admin',
            'permissions' => [
                OrganizationPermission::ManageOrganization,
                OrganizationPermission::ManageMembers,
                OrganizationPermission::ManageRoles,
            ],
        ],
        'manager' => [
            'name'        => 'Manager',
            'permissions' => [
                OrganizationPermission::ManageMembers,
            ],
        ],
        'member' => [
            'name'        => 'Member',
            'permissions' => [],
        ],
    ];

    public function __construct(private readonly TenantWithDatabase $tenant) {}

    public function handle(): void
    {
        $this->tenant->run(function () {
            DB::transaction(function () {
                foreach (self::DEFAULT_ROLES as $slug => $definition) {
                    $role = Role::firstOrCreate(['slug' => $slug], ['name' => $definition['name']]);

                    foreach ($definition['permissions'] as $permission) {
                        $role->rolePermissions()->firstOrCreate(['permission' => $permission->value]);
                    }
                }
            });
        });
    }
}
