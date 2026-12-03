<?php

declare(strict_types = 1);

use App\Enums\SuspiciousCommandRule;

test('the five critical rules are critical', function (): void {
    expect(SuspiciousCommandRule::ChronosTampering->isCritical())->toBeTrue()
        ->and(SuspiciousCommandRule::ReverseShell->isCritical())->toBeTrue()
        ->and(SuspiciousCommandRule::SecurityDisabled->isCritical())->toBeTrue()
        ->and(SuspiciousCommandRule::SystemLogTampering->isCritical())->toBeTrue()
        ->and(SuspiciousCommandRule::PrivilegeEscalation->isCritical())->toBeTrue();
});

test('the warning rules are not critical', function (): void {
    expect(SuspiciousCommandRule::DownloadAndExecute->isCritical())->toBeFalse()
        ->and(SuspiciousCommandRule::HistoryTampering->isCritical())->toBeFalse()
        ->and(SuspiciousCommandRule::ObfuscatedExecution->isCritical())->toBeFalse();
});

test('exactly five rules are critical', function (): void {
    $critical = array_filter(
        SuspiciousCommandRule::cases(),
        fn(SuspiciousCommandRule $rule): bool => $rule->isCritical(),
    );

    expect($critical)->toHaveCount(5);
});
