<?php

declare(strict_types = 1);

namespace App\Policies;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;

class SuspiciousActivityEventPolicy
{
    use ResolvesCurrentOrganization;

    /**
     * Any active member may report their own suspicious activity. No monitoring setting covers commands or
     * artificial activity yet; once the desktop app collects them, gate this on those settings like
     * UsbDeviceEventPolicy does.
     */
    public function store(User $user, Organization $organization): bool
    {
        return $user->isMemberOf($organization);
    }

    public function viewAny(User $user): bool
    {
        return $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ViewSecurityEvents);
    }

    /**
     * Nobody reviews or dismisses an event about themselves, so the person it is about can never clear it from the
     * other admins' open count.
     */
    public function update(User $user, SuspiciousActivityEvent $event): bool
    {
        return $event->user_id !== $user->id
            && $this->hasCurrentOrganizationPermission($user, OrganizationPermission::ViewSecurityEvents);
    }
}
