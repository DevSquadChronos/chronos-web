<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\TimeEntries\ResolveManualSpans;
use App\Actions\TimeEntries\ResolveUnsyncedSeconds;
use App\Actions\TimeOff\ResolveExpectedDaySeconds;
use App\DTO\Reports\TodayQueryDTO;
use App\DTO\Reports\TodayRowDTO;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

readonly class BuildTodayReport
{
    public function __construct(
        private SummarizePersonDay     $summarizePersonDay,
        private ResolveUnsyncedSeconds $resolveUnsyncedSeconds,
        private ResolveExpectedDaySeconds $resolveExpectedDaySeconds,
        private ResolveManualSpans $resolveManualSpans,
    ) {}

    /** @return list<TodayRowDTO> */
    public function handle(Organization $organization, TodayQueryDTO $query, CarbonImmutable $now): array
    {
        $rows = [];

        foreach ($this->members($organization, $query)->groupBy(fn(User $member): string => $member->resolvedTimezone()) as $timezone => $group) {
            $dayStart = $now->setTimezone((string) $timezone)->startOfDay();

            /** @var Collection<int, TimeEntry> $entries */
            $entries = TimeEntry::query()
                ->touchingDay(
                    $group->pluck('id')->map(fn(int | string $id): int => (int) $id)->all(),
                    $dayStart->utc(),
                    $dayStart->addDay()->utc(),
                    $this->projectScope($query),
                    keepUnassigned: is_null($query->projectIds),
                )
                ->with('project:id,name')
                ->get();

            $unsynced    = $this->resolveUnsyncedSeconds->handle($entries);
            $manualSpans = $this->resolveManualSpans->handle($entries);
            $byPerson    = $entries->groupBy('user_id');

            foreach ($group as $member) {
                $rows[] = $this->summarizePersonDay->handle(
                    $member,
                    $byPerson->get($member->id, new Collection()),
                    $unsynced,
                    $manualSpans,
                    $now,
                    $this->resolveExpectedDaySeconds->handle($organization, $member, $dayStart),
                );
            }
        }

        usort($rows, fn(TodayRowDTO $firstRow, TodayRowDTO $secondRow): int => [$firstRow->status->group(), mb_strtolower($firstRow->name)] <=> [$secondRow->status->group(), mb_strtolower($secondRow->name)]);

        return $rows;
    }

    /** @return Collection<int, User> */
    private function members(Organization $organization, TodayQueryDTO $query): Collection
    {
        return $organization->activeUsers()
            ->when(
                !is_null($query->visibleUserIds),
                fn($users) => $users->whereIn('users.id', $query->visibleUserIds ?? [])
            )
            ->when(
                $query->userIds,
                fn($users, array $userIds) => $users->whereIn('users.id', $userIds)
            )
            ->when(
                $query->roleSlugs,
                fn($users, array $roleSlugs) => $users->whereIn('organization_user.role_id', $organization->roles()->whereIn('slug', $roleSlugs)->pluck('id'))
            )
            ->orderBy('users.name')
            ->get();
    }

    /** @return ?array<int, int> */
    private function projectScope(TodayQueryDTO $query): ?array
    {
        if (is_null($query->visibleProjectIds)) {
            return $query->projectIds;
        }

        if (is_null($query->projectIds)) {
            return $query->visibleProjectIds;
        }

        return array_values(array_intersect($query->visibleProjectIds, $query->projectIds));
    }
}
