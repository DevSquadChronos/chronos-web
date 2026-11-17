<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\User;
use Tests\Support\ActivityBaselineReport;

function seedBaselinePeople(Organization $organization, int $count): void
{
    foreach (range(1, $count) as $index) {
        $person = reportsMember($organization, 'Person ' . $index);
        $person->update(['timezone' => $index % 2 === 0 ? 'Asia/Tokyo' : 'UTC']);
        $session = baselineSession($organization, $person);

        trackBaseline($session, '2026-10-19', 70, timezone: $person->timezone);
        trackActivity($session, '2026-10-19 09:00', 20, 30, $person->timezone);
    }
}

function baselineQueryCount(User $owner): int
{
    $queries = capturedQueries(fn() => ActivityBaselineReport::rows($owner));

    return queriesTouching($queries, 'activities');
}

test('the number of activity queries does not grow with the number of people', function (): void {
    ['owner' => $few, 'organization' => $small] = reportsOrganization();
    seedBaselinePeople($small, 4);
    $fewQueries = baselineQueryCount($few);

    $many = User::factory()->withOrganization()->create();
    seedBaselinePeople($many->currentOrganization, 30);

    expect(baselineQueryCount($many))->toBe($fewQueries)
        ->and($fewQueries)->toBeLessThanOrEqual(4);
});
