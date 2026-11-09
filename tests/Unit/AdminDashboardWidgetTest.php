<?php

declare(strict_types = 1);

use App\Enums\AdminDashboardWidget;
use App\Enums\DashboardScope;

test('organization and project scope are entitled to every widget', function (DashboardScope $scope): void {
    expect(AdminDashboardWidget::visibleIn($scope))->toBe(AdminDashboardWidget::cases());
})->with([
    DashboardScope::Organization,
    DashboardScope::Projects,
]);

test('self scope is denied the widgets that describe other people', function (): void {
    $visible = AdminDashboardWidget::visibleIn(DashboardScope::Self);

    expect($visible)->not->toContain(AdminDashboardWidget::ActiveProjects)
        ->and($visible)->not->toContain(AdminDashboardWidget::TeamMembers)
        ->and($visible)->not->toContain(AdminDashboardWidget::TeamActivity)
        ->and($visible)->toHaveCount(count(AdminDashboardWidget::cases()) - 3);
});

test('the widgets self scope keeps describe only the caller', function (AdminDashboardWidget $widget): void {
    expect($widget->availableIn(DashboardScope::Self))->toBeTrue();
})->with([
    AdminDashboardWidget::TotalTracked,
    AdminDashboardWidget::DailyAverage,
    AdminDashboardWidget::Screenshots,
    AdminDashboardWidget::HoursPerDay,
    AdminDashboardWidget::TimeByProject,
]);

test('every widget is accounted for by the scope rule', function (AdminDashboardWidget $widget): void {
    expect($widget->availableIn(DashboardScope::Organization))->toBeTrue();
})->with(AdminDashboardWidget::cases());
