<?php

declare(strict_types = 1);

use App\Enums\TeamDashboardWidget;

test('the people sections share one deferred group', function (TeamDashboardWidget $widget): void {
    expect($widget->group())->toBe('people');
})->with([
    TeamDashboardWidget::Summary,
    TeamDashboardWidget::ComparePeople,
    TeamDashboardWidget::UnusualActivity,
]);

test('the other sections are deferred in their own group', function (TeamDashboardWidget $widget): void {
    expect($widget->group())->toBe($widget->value);
})->with([
    TeamDashboardWidget::RecentScreencasts,
    TeamDashboardWidget::TopProjects,
    TeamDashboardWidget::TopTasks,
]);

test('the slots are the prop names of every section', function (): void {
    expect(TeamDashboardWidget::slots())
        ->toBe(['summary', 'comparePeople', 'unusualActivity', 'recentScreencasts', 'topProjects', 'topTasks']);
});
