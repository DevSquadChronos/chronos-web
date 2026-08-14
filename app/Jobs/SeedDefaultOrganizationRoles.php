<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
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

    public function __construct(private readonly TenantWithDatabase $tenant) {}

    public function handle(): void
    {
        $this->tenant->run(function () {
            DB::transaction(function () {
                foreach (DefaultOrganizationRoles::definitions() as $slug => $definition) {
                    $role = Role::query()->firstOrCreate(['slug' => $slug], ['name' => $definition['name']]);

                    foreach ($definition['permissions'] as $permission) {
                        $role->rolePermissions()->firstOrCreate(['permission' => $permission->value]);
                    }
                }
            });
        });
    }
}
