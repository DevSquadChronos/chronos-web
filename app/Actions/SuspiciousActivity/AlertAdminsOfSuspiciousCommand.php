<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\AlertNotificationKind;
use App\Enums\SuspiciousCommandRule;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AlertAdminsOfSuspiciousCommand
{
    private const string GENERIC_RULE_NAME = 'Suspicious command';

    public function handle(SuspiciousActivityEvent $event, ?string $rule): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $ruleName = $rule === null ? self::GENERIC_RULE_NAME : (SuspiciousCommandRule::tryFrom($rule)?->label() ?? self::GENERIC_RULE_NAME);
        $body     = "{$event->user->name} ran a suspicious command: {$ruleName}.";

        $this->recipients($organization, $event->user_id)->each(fn(int $recipientId) => event(new AlertNotification(
            recipientId: $recipientId,
            id: "suspicious-activity-event:{$event->id}:{$event->occurrences}",
            kind: AlertNotificationKind::SuspiciousCommand,
            title: 'Suspicious command detected',
            body: $body,
            organizationSlug: $organization->slug,
        )));
    }

    /** @return Collection<int, int> */
    private function recipients(Organization $organization, int $memberId): Collection
    {
        return DB::table('organization_user')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::ADMIN)
            ->where('organization_user.user_id', '!=', $memberId)
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id): int => (int) $id);
    }
}
