<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Enums\QueuePriority;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class RefreshRolePermissionsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Organization $organization, public readonly string $roleSlug)
    {
        $this->onQueue(QueuePriority::LowPriority);
    }

    public function handle(): void
    {
        $this->organization->run(function () {
            $this->organization->users()
                ->wherePivot('role', $this->roleSlug)
                ->get()
                ->each(fn(User $user) => $user->refreshOrganizationPermissions($this->organization));
        });
    }
}
