<?php

declare(strict_types = 1);

use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventType;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\SuspiciousCommandRule;

test('each command rule has the severity of the security table', function (SuspiciousCommandRule $rule, SecurityEventSeverity $severity): void {
    expect($rule->severity())->toBe($severity)
        ->and(SuspiciousActivityPattern::SuspiciousCommand->severity($rule))->toBe($severity);
})->with([
    'chronos stopped or removed'  => [SuspiciousCommandRule::ChronosTampering, SecurityEventSeverity::High],
    'reverse shell'               => [SuspiciousCommandRule::ReverseShell, SecurityEventSeverity::High],
    'macOS protection turned off' => [SuspiciousCommandRule::SecurityDisabled, SecurityEventSeverity::High],
    'system logs erased'          => [SuspiciousCommandRule::SystemLogTampering, SecurityEventSeverity::High],
    'administrator privileges'    => [SuspiciousCommandRule::PrivilegeEscalation, SecurityEventSeverity::Medium],
    'downloaded script executed'  => [SuspiciousCommandRule::DownloadAndExecute, SecurityEventSeverity::Medium],
    'obfuscated payload executed' => [SuspiciousCommandRule::ObfuscatedExecution, SecurityEventSeverity::Medium],
    'shell history cleared'       => [SuspiciousCommandRule::HistoryTampering, SecurityEventSeverity::Medium],
]);

test('a suspicious command with no known rule is medium severity', function (): void {
    expect(SuspiciousActivityPattern::SuspiciousCommand->severity(null))->toBe(SecurityEventSeverity::Medium);
});

test('patterns without a rule have a fixed severity', function (SuspiciousActivityPattern $pattern, SecurityEventSeverity $severity): void {
    expect($pattern->severity(null))->toBe($severity);
})->with([
    'external device'     => [SuspiciousActivityPattern::ExternalDevice, SecurityEventSeverity::High],
    'artificial activity' => [SuspiciousActivityPattern::ArtificialActivity, SecurityEventSeverity::High],
    'git remote changed'  => [SuspiciousActivityPattern::GitRemoteChanged, SecurityEventSeverity::Low],
]);

test('every pattern belongs to exactly one security type', function (): void {
    $grouped = collect(SecurityEventType::cases())
        ->flatMap(fn(SecurityEventType $type) => collect($type->patterns())->map(fn(SuspiciousActivityPattern $pattern) => [$pattern, $type]));

    expect($grouped)->toHaveCount(count(SuspiciousActivityPattern::cases()));

    foreach ($grouped as [$pattern, $type]) {
        expect($pattern->securityType())->toBe($type);
    }
});
