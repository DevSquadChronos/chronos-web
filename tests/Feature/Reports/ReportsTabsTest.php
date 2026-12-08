<?php

declare(strict_types = 1);

use App\Enums\ReportTab;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('the page lists the eight tabs in order', function (): void {
    ['owner' => $owner] = reportsOrganization();

    actingAs($owner)
        ->get(reportsUrl($owner->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('tab', 'overview')
            ->where('tabs', [
                ['value' => 'overview', 'label' => 'Overview'],
                ['value' => 'today', 'label' => 'Today'],
                ['value' => 'activity-baseline', 'label' => 'Activity baseline'],
                ['value' => 'apps-meetings', 'label' => 'Apps & meetings'],
                ['value' => 'manual-time', 'label' => 'Manual time'],
                ['value' => 'paid-time-off', 'label' => 'Paid time off'],
                ['value' => 'estimates', 'label' => 'Estimates'],
                ['value' => 'suspicious-activity', 'label' => 'Suspicious activity'],
            ]));
});

test('switching tab keeps the period and the filters', function (ReportTab $tab): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev = reportsMember($organization, 'Dev One');
    reportsTrack($organization, $dev, $project);

    $query = ['period' => 'this-month', 'team' => ['member'], 'project' => [$project->id], 'person' => [$dev->id]];

    actingAs($owner)
        ->get(reportsUrl($organization, [...$query, 'tab' => $tab->value]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('tab', $tab->value)
            ->where('period', 'this-month')
            ->where('window.startDate', '2026-10-01')
            ->where('filters', [
                'teams'    => ['member'],
                'people'   => [(string) $dev->id],
                'projects' => [(string) $project->id],
            ]));
})->with(ReportTab::cases());
