<?php

declare(strict_types = 1);

namespace App\Enums;

enum SuspiciousActivityPattern: string
{
    case ExternalDevice     = 'external_device';
    case SuspiciousCommand  = 'suspicious_command';
    case ArtificialActivity = 'artificial_activity';
    case GitRemoteChanged   = 'git_remote_changed';

    /**
     * Patterns the desktop app reports through the generic endpoint. External devices and git remotes are derived
     * from their own reports, so accepting them here would count them twice.
     *
     * @return array<int, self>
     */
    public static function reportedDirectly(): array
    {
        return array_values(array_filter(self::cases(), fn(self $pattern) => $pattern->isReportedDirectly()));
    }

    public function isReportedDirectly(): bool
    {
        return match ($this) {
            self::SuspiciousCommand, self::ArtificialActivity => true,
            self::ExternalDevice, self::GitRemoteChanged      => false,
        };
    }

    /**
     * A suspicious command takes the severity of the rule it matched; one with no known rule is medium.
     */
    public function severity(?SuspiciousCommandRule $rule): SecurityEventSeverity
    {
        return match ($this) {
            self::SuspiciousCommand                        => $rule?->severity() ?? SecurityEventSeverity::Medium,
            self::ExternalDevice, self::ArtificialActivity => SecurityEventSeverity::High,
            self::GitRemoteChanged                         => SecurityEventSeverity::Low,
        };
    }

    public function securityType(): SecurityEventType
    {
        return match ($this) {
            self::SuspiciousCommand, self::GitRemoteChanged => SecurityEventType::Command,
            self::ExternalDevice                            => SecurityEventType::Device,
            self::ArtificialActivity                        => SecurityEventType::Pattern,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ExternalDevice     => __('External device connected'),
            self::SuspiciousCommand  => __('Suspicious command executed'),
            self::ArtificialActivity => __('Artificial activity'),
            self::GitRemoteChanged   => __('Git remote changed'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ExternalDevice     => __('An external storage device, such as a USB drive, was connected.'),
            self::SuspiciousCommand  => __('The person ran a command flagged as suspicious.'),
            self::ArtificialActivity => __('Repetitive, machine-like input that keeps someone looking active without real work, such as a mouse jiggler or an auto-clicker.'),
            self::GitRemoteChanged   => __("A repository's remote was added, changed or removed."),
        };
    }

    /**
     * What the person did, read after their name: "Robert Grey connected an external device".
     */
    public function action(): string
    {
        return match ($this) {
            self::ExternalDevice     => __('connected an external device'),
            self::SuspiciousCommand  => __('used a suspicious command'),
            self::ArtificialActivity => __('had artificial activity detected'),
            self::GitRemoteChanged   => __('changed a git remote'),
        };
    }
}
