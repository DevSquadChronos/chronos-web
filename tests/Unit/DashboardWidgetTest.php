<?php

declare(strict_types = 1);

use App\Enums\DashboardScope;
use App\Enums\DashboardWidget;

test('organization and project scope are entitled to every widget', function (DashboardScope $scope) {
    expect(DashboardWidget::visibleIn($scope))->toBe(DashboardWidget::cases());
})->with([
    DashboardScope::Organization,
    DashboardScope::Projects,
]);

test('self scope is denied the widgets that describe other people', function () {
    $visible = DashboardWidget::visibleIn(DashboardScope::Self);

    expect($visible)->not->toContain(DashboardWidget::ActiveProjects)
        ->and($visible)->not->toContain(DashboardWidget::TeamMembers)
        ->and($visible)->not->toContain(DashboardWidget::TeamActivity)
        ->and($visible)->toHaveCount(count(DashboardWidget::cases()) - 3);
});

test('the widgets self scope keeps describe only the caller', function (DashboardWidget $widget) {
    expect($widget->availableIn(DashboardScope::Self))->toBeTrue();
})->with([
    DashboardWidget::TotalTracked,
    DashboardWidget::DailyAverage,
    DashboardWidget::Screenshots,
    DashboardWidget::HoursPerDay,
    DashboardWidget::TimeByProject,
]);

test('every widget is accounted for by the scope rule', function (DashboardWidget $widget) {
    expect($widget->availableIn(DashboardScope::Organization))->toBeTrue();
})->with(DashboardWidget::cases());
