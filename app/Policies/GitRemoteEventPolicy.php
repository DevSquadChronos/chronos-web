<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Actions\Monitoring\ResolveMonitoringSettings;
use App\Models\Organization;
use App\Models\User;

class GitRemoteEventPolicy
{
    public function __construct(private readonly ResolveMonitoringSettings $resolveMonitoringSettings) {}

    public function store(User $user, Organization $organization): bool
    {
        if (!$user->isMemberOf($organization)) {
            return false;
        }

        return $this->resolveMonitoringSettings->handle($user->organizationRole($organization), $user)['gitRemoteMonitoring'];
    }
}
