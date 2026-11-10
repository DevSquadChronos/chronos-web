<?php

declare(strict_types = 1);

use App\Actions\Reports\BuildTodayReport;
use App\DTO\Reports\TodayQueryDTO;
use App\Models\User;
use Carbon\CarbonImmutable;
use Tests\Support\TodayReport;

test('the report reads time entries once per time zone, not once per person', function (): void {
    $now    = CarbonImmutable::parse('2026-11-04T15:00:00Z');
    $owner  = User::factory()->withOrganization()->create();
    $org    = $owner->currentOrganization;
    $people = [
        TodayReport::member($org, 'Ana', 'Australia/Brisbane'),
        TodayReport::member($org, 'Bruno', 'Australia/Brisbane'),
        TodayReport::member($org, 'Caio', 'UTC'),
        TodayReport::member($org, 'Dora', 'UTC'),
        TodayReport::member($org, 'Eli', 'America/Denver'),
    ];

    foreach ($people as $person) {
        editTimeEntryFor($org, $person, editTimeProjectFor($org, $person, "Project {$person->id}"), '2026-11-04T09:00:00Z', '2026-11-04T10:00:00Z');
    }

    $queries = capturedQueries(fn() => $org->run(
        fn() => app(BuildTodayReport::class)->handle($org, new TodayQueryDTO(), $now),
    ));

    expect(queriesTouching($queries, 'from `time_entries`'))->toBe(3);
});
