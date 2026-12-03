<?php

declare(strict_types = 1);

use App\Models\PtoRequest;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

use function Pest\Laravel\actingAs;

use Tests\Support\TodayReport;

test('a day off approved from a request shows as time off in the today report, not as missing time', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));

    $owner     = User::factory()->withOrganization()->create();
    $org       = $owner->currentOrganization;
    $approver  = activeMemberOf($org, DefaultOrganizationRoles::MANAGER);
    $requester = TodayReport::member($org, 'Dora', 'UTC');
    $request   = $org->run(fn() => PtoRequest::factory()->create([
        'user_id' => $requester->id, 'date' => '2026-11-04', 'expected_seconds' => 8 * 3600,
    ]));

    actingAs($approver)
        ->post(route('timeOff.approve', ['organization' => $org->slug, 'ptoRequest' => $request->id]))
        ->assertRedirect();

    $row = TodayReport::rowOf(TodayReport::rows($owner), $requester);

    expect($row['status'])->toBe('time_off');
});
