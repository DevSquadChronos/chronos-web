<?php

declare(strict_types = 1);

namespace App\Enums;

use App\Actions\Dashboard\CountExternalDevices;
use App\Actions\Dashboard\CountSuspiciousCommands;
use App\Actions\Dashboard\DetectOverworkSignals;
use App\Actions\Dashboard\ListHighManualTime;
use App\Actions\Dashboard\MeasureAgentCoverage;
use App\Actions\Dashboard\MeasureArtificialActivity;
use App\Actions\Dashboard\MeasureCompanyKpis;
use App\Actions\Dashboard\MeasureFocusTime;
use App\Actions\Dashboard\MeasureManualTime;
use App\Actions\Dashboard\MeasureTeamUtilization;
use App\Actions\Dashboard\MeasureTimeAllocation;
use App\Actions\Dashboard\RankCompanyProjects;
use App\DTO\Dashboard\CompanyDashboardQueryDTO;

enum CompanyDashboardWidget: string
{
    case Kpis           = 'kpis';
    case TimeByProject  = 'timeByProject';
    case TimeAllocation = 'timeAllocation';
    case Utilization    = 'utilization';
    case ManualTime     = 'manualTime';
    case Overwork       = 'overwork';
    case Focus          = 'focus';
    case Risk           = 'risk';
    case NeedsAttention = 'needsAttention';

    /**
     * Widgets built from the same per-person tracked time share one deferred request.
     */
    public function group(): string
    {
        return match ($this) {
            self::Kpis, self::TimeAllocation, self::Utilization, self::ManualTime => 'time',
            default                                                               => $this->value,
        };
    }

    /** @return array<int, string> */
    public static function slots(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<string, mixed> */
    public function measure(CompanyDashboardQueryDTO $query): array
    {
        return match ($this) {
            self::Kpis           => app(MeasureCompanyKpis::class)->handle($query),
            self::TimeByProject  => app(RankCompanyProjects::class)->handle($query),
            self::TimeAllocation => app(MeasureTimeAllocation::class)->handle($query),
            self::Utilization    => app(MeasureTeamUtilization::class)->handle($query),
            self::ManualTime     => app(MeasureManualTime::class)->handle($query),
            self::Overwork       => app(DetectOverworkSignals::class)->handle($query),
            self::Focus          => app(MeasureFocusTime::class)->handle($query),
            self::Risk           => [
                ...app(CountExternalDevices::class)->handle($query),
                ...app(CountSuspiciousCommands::class)->handle($query),
                ...app(MeasureAgentCoverage::class)->handle($query),
                'suspiciousActivityPatterns' => ['percent' => app(MeasureArtificialActivity::class)->handle($query)['percent']],
            ],
            self::NeedsAttention => app(ListHighManualTime::class)->handle($query),
        };
    }
}
