<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/** @param array<string, mixed> $attributes */
function dashboardCapture(Organization $organization, TimeEntry $entry, string $capturedAtUtc, array $attributes = []): Screenshot
{
    return $organization->run(fn() => Screenshot::factory()->create([
        'time_entry_id' => $entry->id,
        'captured_at'   => CarbonImmutable::parse($capturedAtUtc, 'UTC'),
        ...$attributes,
    ]));
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 20:00:00', 'UTC'));
});

test('the six newest screencasts of the window come first', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $organization = $user->currentOrganization;
    $entry        = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC'), 8 * 3600);

    $captures = collect(range(0, 7))->map(
        fn(int $hour) => dashboardCapture($organization, $entry, sprintf('2026-10-07 %02d:30:00', 8 + $hour))
    );

    $items = userDashboardSlot($user, 'recentScreencasts')['data'];

    expect($items)->toHaveCount(6)
        ->and(array_column($items, 'id'))->toBe($captures->reverse()->take(6)->pluck('id')->values()->all());
});

test('only the user own screencasts inside the window are listed', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    $own       = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC'), 3600);
    $yesterday = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-06 08:00:00', 'UTC'), 3600);
    $theirs    = userDashboardEntry($organization, $teammate, CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC'), 3600);

    $kept = dashboardCapture($organization, $own, '2026-10-07 08:10:00');
    dashboardCapture($organization, $yesterday, '2026-10-06 08:10:00');
    dashboardCapture($organization, $theirs, '2026-10-07 08:20:00');

    expect(array_column(userDashboardSlot($user, 'recentScreencasts')['data'], 'id'))->toBe([$kept->id]);
});

test('deleted screencasts and screencasts of deleted entries are excluded', function (): void {
    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $organization = $user->currentOrganization;

    $entry        = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC'), 3600);
    $deletedEntry = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 10:00:00', 'UTC'), 3600);

    $kept = dashboardCapture($organization, $entry, '2026-10-07 08:10:00');
    dashboardCapture($organization, $entry, '2026-10-07 08:20:00', ['deleted_at' => now()]);
    dashboardCapture($organization, $deletedEntry, '2026-10-07 10:10:00');

    $organization->run(fn() => $deletedEntry->delete());

    expect(array_column(userDashboardSlot($user, 'recentScreencasts')['data'], 'id'))->toBe([$kept->id]);
});

test('each screencast has the capture resource shape', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('screenshots/example.png', 'fake-bytes');

    $user         = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $organization = $user->currentOrganization;
    $entry        = userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-07 08:00:00', 'UTC'), 3600);

    $capture = dashboardCapture($organization, $entry, '2026-10-07 08:10:00', [
        'disk'                      => 'local',
        'path'                      => 'screenshots/example.png',
        'display_index'             => 1,
        'keyboard_activity_percent' => 40,
        'mouse_activity_percent'    => 70,
    ]);

    $item = userDashboardSlot($user, 'recentScreencasts')['data'][0];

    expect(array_keys($item))->toBe(['id', 'displayIndex', 'capturedAt', 'thumbnailUrl', 'keyboardActivityPercent', 'mouseActivityPercent', 'durationSeconds', 'keystrokes', 'mouseMovements'])
        ->and($item['id'])->toBe($capture->id)
        ->and($item['displayIndex'])->toBe(1)
        ->and($item['capturedAt'])->toBe('2026-10-07T08:10:00.000Z')
        ->and($item['thumbnailUrl'])->toContain('screenshots/example.png?expiration=')
        ->and($item['keyboardActivityPercent'])->toBe(40)
        ->and($item['mouseActivityPercent'])->toBe(70);
});
