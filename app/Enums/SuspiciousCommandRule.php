<?php

declare(strict_types = 1);

namespace App\Enums;

enum SuspiciousCommandRule: string
{
    case DownloadAndExecute  = 'download_and_execute';
    case ChronosTampering    = 'chronos_tampering';
    case HistoryTampering    = 'history_tampering';
    case SecurityDisabled    = 'security_disabled';
    case ReverseShell        = 'reverse_shell';
    case ObfuscatedExecution = 'obfuscated_execution';
    case PrivilegeEscalation = 'privilege_escalation';
    case SystemLogTampering  = 'system_log_tampering';

    public function label(): string
    {
        return match ($this) {
            self::DownloadAndExecute  => __('Downloaded script executed'),
            self::ChronosTampering    => __('Chronos stopped or removed'),
            self::HistoryTampering    => __('Shell history cleared or disabled'),
            self::SecurityDisabled    => __('macOS protection turned off'),
            self::ReverseShell        => __('Reverse shell or raw listener'),
            self::ObfuscatedExecution => __('Obfuscated payload executed'),
            self::PrivilegeEscalation => __('Administrator privileges gained'),
            self::SystemLogTampering  => __('System logs deleted or erased'),
        };
    }

    public function severity(): SecurityEventSeverity
    {
        return match ($this) {
            self::ChronosTampering,
            self::ReverseShell,
            self::SecurityDisabled,
            self::SystemLogTampering => SecurityEventSeverity::High,
            self::PrivilegeEscalation,
            self::DownloadAndExecute,
            self::ObfuscatedExecution,
            self::HistoryTampering => SecurityEventSeverity::Medium,
        };
    }

    public function isCritical(): bool
    {
        return match ($this) {
            self::ChronosTampering,
            self::ReverseShell,
            self::SecurityDisabled,
            self::SystemLogTampering,
            self::PrivilegeEscalation => true,
            self::DownloadAndExecute,
            self::HistoryTampering,
            self::ObfuscatedExecution => false,
        };
    }
}
