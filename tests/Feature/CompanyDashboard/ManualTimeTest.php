<?php

declare(strict_types = 1);

use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

test('manual time counts only the people who have some and adds up their seconds', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-05 12:00:00', 'UTC'));

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);
    $tracked      = activeMemberOf($organization);
    $start        = CarbonImmutable::parse('2026-11-03 09:00', 'UTC');

    userDashboardEntry($organization, $first, $start, 3600);
    userDashboardEntry($organization, $second, $start, 1800);
    $organization->run(fn() => TimeEntry::query()->update(['manually_adjusted_at' => $start]));
    userDashboardEntry($organization, $tracked, $start, 7200);

    expect(companyDashboardSlot($owner, 'manualTime'))->toBe(['people' => 2, 'totalSeconds' => 5400]);
});
