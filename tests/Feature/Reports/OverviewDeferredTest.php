<?php

declare(strict_types = 1);

use App\Enums\ReportTab;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('overview is a deferred prop on the overview tab', function (): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    actingAs($owner)
        ->get(reportsUrl($organization, ['period' => 'this-week']))
        ->assertInertia(fn(Assert $page) => $page
            ->missing('overview')
            ->loadDeferredProps(fn(Assert $reloaded) => $reloaded
                ->has('overview.days', 4)
                ->has('overview.people', 1)
                ->where('overview.people.0.name', 'Olivia Owner')
                ->has('overview.totals')));
});

test('overview is never sent for other tabs', function (ReportTab $tab): void {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    $page = actingAs($owner)->get(reportsUrl($organization, ['tab' => $tab->value]))->assertOk()->viewData('page');

    expect($page['props'])->not->toHaveKey('overview')
        ->and(collect($page['deferredProps'] ?? [])->flatten()->all())->not->toContain('overview');
})->with(array_values(array_filter(ReportTab::cases(), fn(ReportTab $tab) => $tab !== ReportTab::Overview)));

test('overview is never sent when no one matches the filters', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $page = actingAs($owner)->get(reportsUrl($organization, ['project' => [$project->id]]))->assertOk()->viewData('page');

    expect($page['props']['hasPeople'])->toBeFalse()
        ->and($page['props'])->not->toHaveKey('overview')
        ->and(collect($page['deferredProps'] ?? [])->flatten()->all())->not->toContain('overview');
});
