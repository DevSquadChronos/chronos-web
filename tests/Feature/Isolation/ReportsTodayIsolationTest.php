<?php

declare(strict_types = 1);

use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

test('the today report never lists people or time of another organization', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));

    $owner      = User::factory()->withOrganization()->create();
    $colleague  = activeMemberOf($owner->currentOrganization);
    $otherOwner = User::factory()->withOrganization()->create();
    $stranger   = activeMemberOf($otherOwner->currentOrganization);

    $project = editTimeProjectFor($owner->currentOrganization, $colleague);
    editTimeEntryFor($owner->currentOrganization, $colleague, $project, '2026-11-04T09:00:00Z', '2026-11-04T11:00:00Z');

    $otherProject = editTimeProjectFor($otherOwner->currentOrganization, $stranger);
    editTimeEntryFor($otherOwner->currentOrganization, $stranger, $otherProject, '2026-11-04T09:00:00Z', '2026-11-04T13:00:00Z');

    $rows = TodayReport::rows($owner);

    expect(collect($rows)->pluck('userId')->all())
        ->toContain($owner->id, $colleague->id)
        ->not->toContain($stranger->id, $otherOwner->id)
        ->and(collect($rows)->firstWhere('userId', $colleague->id)['workedSeconds'])->toBe(7200);
});
