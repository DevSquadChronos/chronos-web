<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\UserDashboardWindowDTO;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\LazyCollection;

class BuildUserDashboardExportRows
{
    public const array HEADER = ['Date', 'Start', 'End', 'Duration', 'Project', 'Task', 'Type'];

    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /** @return LazyCollection<int, list<string>> */
    public function handle(Organization $organization, User $user, UserDashboardWindowDTO $window): LazyCollection
    {
        return TimeEntry::query()
            ->where('organization_id', $organization->id)
            ->forMemberDay($user->id, $window->from, $window->to)
            ->whereNotNull('ended_at')
            ->with(['project:id,name', 'task:id,title'])
            ->lazy(500)
            ->map(fn(TimeEntry $entry) => $this->row($entry, $window->timezone));
    }

    /** @return list<string> */
    private function row(TimeEntry $entry, string $timezone): array
    {
        $startedAt = $entry->started_at->copy()->setTimezone($timezone);

        /** @var Carbon $endedAt */
        $endedAt = $entry->ended_at;

        return [
            $startedAt->format('Y-m-d'),
            $startedAt->format('H:i'),
            $endedAt->copy()->setTimezone($timezone)->format('H:i'),
            $this->duration($entry->tracked_seconds),
            $this->escapeFormula($entry->project->name),
            $this->escapeFormula($entry->task->title ?? 'No task'),
            $entry->isManuallyAdjusted() ? 'Manually adjusted' : 'Worked',
        ];
    }

    private function duration(int $seconds): string
    {
        return sprintf('%d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
