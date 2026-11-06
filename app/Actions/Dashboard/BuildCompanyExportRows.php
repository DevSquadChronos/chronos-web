<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\CompanyDashboardWidget;

class BuildCompanyExportRows
{
    public const array HEADER = ['Section', 'Metric', 'Team', 'Value', 'Change vs previous period'];

    private const string NOT_AVAILABLE = 'Not available yet';

    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /** @return list<list<string>> */
    public function handle(CompanyDashboardQueryDTO $query): array
    {
        $data = [];

        foreach (CompanyDashboardWidget::cases() as $widget) {
            $data[$widget->value] = $widget->measure($query);
        }

        $team = $query->roleSlug ?? 'All teams';

        return [
            self::HEADER,
            ['Report', 'Period', $team, "{$query->window->startDate} to {$query->window->endDate}", "{$query->previous->startDate} to {$query->previous->endDate}"],
            ...$this->whereTimeWent($data, $team),
            ...$this->teamHealth($data),
            ...$this->riskAndSecurity($data, $team),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $data
     *
     * @return list<list<string>>
     */
    private function whereTimeWent(array $data, string $team): array
    {
        $kpis = $data['kpis'];
        $rows = [
            ['Where time went', 'Tracked hours', $team, $this->duration($kpis['trackedSeconds']), $this->change($kpis['trackedChange'], '%')],
            ['Where time went', 'Avg tracked per person per working day', $team, $this->duration($kpis['avgPerPersonDaySeconds']), $this->change($kpis['avgPerPersonChange'], 'm')],
            ['Where time went', 'Idle time', $team, "{$kpis['idlePercent']}%", $this->change($kpis['idleChange'], 'pt')],
            ['Where time went', 'Tracking today', $team, "{$kpis['trackingNow']} of {$kpis['activeMembers']}", ''],
        ];

        foreach ($data['timeByProject']['rows'] as $project) {
            $rows[] = [
                'Time by project',
                $this->escape($project['name']),
                $this->escape($project['team'] ?? ''),
                $this->duration($project['trackedSeconds']) . " ({$project['sharePercent']}%, {$project['people']} people)",
                $this->change($project['change'], '%'),
            ];
        }

        foreach ($data['timeAllocation']['categories'] as $category) {
            $rows[] = ['Time allocation', $category['key'] === 'idle' ? 'Idle' : 'Project work', $team, $this->duration($category['seconds']) . " ({$category['sharePercent']}%)", ''];
        }

        $rows[] = ['Time allocation', 'Meetings', $team, self::NOT_AVAILABLE, ''];

        return $rows;
    }

    /**
     * @param array<string, array<string, mixed>> $data
     *
     * @return list<list<string>>
     */
    private function teamHealth(array $data): array
    {
        $rows = [];

        foreach ($data['utilization']['teams'] as $team) {
            $flag = match ($team['flag']) {
                'over'  => ' – Over capacity',
                'under' => ' – Under capacity',
                default => '',
            };
            $rows[] = [
                'Utilization',
                $this->duration($team['trackedSeconds']) . ' of ' . $this->duration($team['expectedSeconds']),
                $this->escape($team['name']),
                ($team['percent'] === null ? '—' : "{$team['percent']}%") . $flag,
                '',
            ];
        }

        $rows[] = ['Productive time trend', 'Share on productive apps', 'All teams', self::NOT_AVAILABLE, ''];

        $overwork = $data['overwork'];
        $rows[]   = ['Overwork signals', 'People averaging over 45h a week', 'All teams', (string) $overwork['over45h'], ''];
        $rows[]   = ['Overwork signals', 'People tracking on weekends', 'All teams', (string) $overwork['weekends'], ''];
        $rows[]   = ['Overwork signals', 'People regularly working after 9 pm', 'All teams', (string) $overwork['lateNights'], ''];

        foreach ($overwork['byTeam'] as $team) {
            $rows[] = ['Overwork signals', 'People with any signal', $this->escape($team['name']), (string) $team['people'], ''];
        }

        $focus  = $data['focus'];
        $rows[] = ['Focus time', 'Company average longest block per day', 'All teams', $focus['companyAverageSeconds'] === null ? '—' : $this->duration($focus['companyAverageSeconds']), $this->change($focus['change'], 'm')];

        foreach ($focus['byTeam'] as $team) {
            $rows[] = ['Focus time', 'Average longest block per day', $this->escape($team['name']), $this->duration($team['averageSeconds']), ''];
        }

        return $rows;
    }

    /**
     * @param array<string, array<string, mixed>> $data
     *
     * @return list<list<string>>
     */
    private function riskAndSecurity(array $data, string $team): array
    {
        return [
            ['Risk and security', 'External devices connected', $team, (string) $data['risk']['externalDevices']['count'], ''],
            ['Risk and security', 'Suspicious commands', $team, self::NOT_AVAILABLE, ''],
            ['Risk and security', 'Agent coverage', $team, self::NOT_AVAILABLE, ''],
            ['Risk and security', 'Suspicious activity patterns', $team, self::NOT_AVAILABLE, ''],
            ['Risk and security', 'Needs attention', $team, self::NOT_AVAILABLE, ''],
        ];
    }

    /** @param array{value: float, direction: string}|null $change */
    private function change(?array $change, string $unit): string
    {
        if ($change === null) {
            return '';
        }

        $sign = match ($change['direction']) {
            'up'    => '+',
            'down'  => '−',
            default => '',
        };

        return "{$sign}{$change['value']}{$unit}";
    }

    private function duration(int $seconds): string
    {
        return sprintf('%d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    private function escape(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
