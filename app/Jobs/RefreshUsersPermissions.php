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
use Illuminate\Support\Collection;

class RefreshUsersPermissions implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @param Collection<int, int> $userIds */
    public function __construct(public readonly Organization $organization, public readonly Collection $userIds)
    {
        $this->onQueue(QueuePriority::LowPriority);
    }

    public function handle(): void
    {
        $this->organization->run(function () {
            $this->organization->users()
                ->whereKey($this->userIds)
                ->each(fn(User $user) => $user->refreshOrganizationPermissions($this->organization));
        });
    }
}
