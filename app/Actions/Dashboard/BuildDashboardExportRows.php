<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuildDashboardExportRows
{
    public const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /** @return list<string> */
    public static function userHeader(): array
    {
        return [__('Date'), __('Start'), __('End'), __('Duration'), __('Project'), __('Task'), __('Type')];
    }

    /** @return list<string> */
    public static function teamHeader(): array
    {
        return [__('Person'), ...self::userHeader()];
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function download(string $filename, Organization $organization, array $userIds, ?array $projectIds, DashboardWindowDTO $window, bool $includePerson): StreamedResponse
    {
        return response()->streamDownload(
            function () use ($organization, $userIds, $projectIds, $window, $includePerson): void {
                $output = fopen('php://output', 'w');

                if ($output === false) {
                    throw new RuntimeException('Unable to open the output stream for the dashboard export.');
                }

                fputcsv($output, $includePerson ? self::teamHeader() : self::userHeader(), escape: '');

                foreach ($this->handle($organization, $userIds, $projectIds, $window, $includePerson) as $row) {
                    fputcsv($output, $row, escape: '');
                }

                fclose($output);
            },
            $filename,
            [
                'Content-Type'  => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'no-store, private',
            ],
        );
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     *
     * @return LazyCollection<int, list<string>>
     */
    public function handle(Organization $organization, array $userIds, ?array $projectIds, DashboardWindowDTO $window, bool $includePerson): LazyCollection
    {
        return TimeEntry::query()
            ->where('organization_id', $organization->id)
            ->forPeopleBetween($userIds, $window->from, $window->to, $projectIds)
            ->whereNotNull('ended_at')
            ->with(['project:id,name', 'task:id,title'])
            ->when($includePerson, fn($entries) => $entries
                ->with('user:id,name')
                ->orderBy(User::query()->select('name')->whereColumn('users.id', 'time_entries.user_id')))
            ->orderBy('started_at')
            ->orderBy('id')
            ->lazy(500)
            ->map(fn(TimeEntry $entry) => $this->row($entry, $window->timezone, $includePerson));
    }

    /** @return list<string> */
    private function row(TimeEntry $entry, string $timezone, bool $includePerson): array
    {
        $startedAt = $entry->started_at->copy()->setTimezone($timezone);

        /** @var Carbon $endedAt */
        $endedAt = $entry->ended_at;

        $row = [
            $startedAt->format('Y-m-d'),
            $startedAt->format('H:i'),
            $endedAt->copy()->setTimezone($timezone)->format('H:i'),
            $this->duration($entry->tracked_seconds),
            self::escapeFormula($entry->project->name ?? __('PTO')),
            self::escapeFormula($entry->task->title ?? __('No task')),
            $entry->isManuallyAdjusted() ? __('Manually adjusted') : __('Worked'),
        ];

        return $includePerson ? [self::escapeFormula($entry->user->name), ...$row] : $row;
    }

    private function duration(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    public static function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
