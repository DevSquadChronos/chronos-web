<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\AlertNotificationKind;
use App\Enums\SuspiciousCommandRule;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;

class AlertAdminsOfSuspiciousCommand
{
    public function handle(SuspiciousActivityEvent $event, ?string $rule): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $recipients = User::query()->whereKey($this->recipientIds($organization, $event->user_id))->get();

        foreach ($recipients as $recipient) {
            $previousLocale = App::getLocale();
            App::setLocale($recipient->preferredLocale());

            try {
                $ruleName = $rule === null ? null : SuspiciousCommandRule::tryFrom($rule)?->label();

                event(new AlertNotification(
                    recipientId: $recipient->id,
                    id: "suspicious-activity-event:{$event->id}",
                    kind: AlertNotificationKind::SuspiciousCommand,
                    title: __('Suspicious command detected'),
                    body: __(':user ran a suspicious command: :rule.', [
                        'user' => $event->user->name,
                        'rule' => $ruleName ?? __('Suspicious command'),
                    ]),
                    organizationSlug: $organization->slug,
                ));
            } finally {
                App::setLocale($previousLocale);
            }
        }
    }

    /** @return list<int> */
    private function recipientIds(Organization $organization, int $memberId): array
    {
        return array_values(DB::table('organization_user')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->where('roles.slug', DefaultOrganizationRoles::ADMIN)
            ->where('organization_user.user_id', '!=', $memberId)
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id): int => (int) $id)
            ->all());
    }
}
