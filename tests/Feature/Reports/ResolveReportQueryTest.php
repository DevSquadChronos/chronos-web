<?php

declare(strict_types = 1);

use App\Actions\Reports\ResolveReportQuery;
use App\Actions\Reports\ResolveReportWindow;
use App\Enums\ReportPeriod;
use App\Enums\ReportTab;

test('the resolved people are every match, unpaginated and ordered by name', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $expected = [$owner->id];

    foreach (range(1, 60) as $number) {
        $expected[] = reportsMember($organization, sprintf('Person %02d', $number))->id;
    }

    $query = $organization->run(fn() => app(ResolveReportQuery::class)->handle(
        $organization,
        $owner,
        app(ResolveReportWindow::class)->handle(ReportPeriod::LastWeek, 'UTC'),
        ReportTab::Overview,
        [],
        [],
        [],
    ));

    expect($query->peopleIds)->toBe($expected)
        ->and($query->hasPeople())->toBeTrue();
});
