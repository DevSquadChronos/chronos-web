<?php

declare(strict_types = 1);

namespace App\Actions\Reports\ActivityBaseline;

use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\DTO\Reports\ActivityBaseline\ActivityBlockDTO;
use App\DTO\Reports\ActivityBaseline\BaselineRowDTO;
use App\DTO\Reports\ActivityBaseline\DailyActivityDTO;
use App\DTO\Reports\ActivityBaseline\FlaggedPeriodDTO;
use App\DTO\Reports\ActivityBaseline\UsualLevelDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The Activity baseline tab: each visible person's activity in the period against their own usual level.
 */
class BuildActivityBaselineReport
{
    public function __construct(
        private readonly MeasureActivityBlocks $measureActivityBlocks,
        private readonly ResolveUsualLevels $resolveUsualLevels,
        private readonly DetectFlaggedPeriods $detectFlaggedPeriods,
        private readonly ResolveVisibleMembers $resolveVisibleMembers,
    ) {}

    /** @return list<BaselineRowDTO> */
    public function handle(User $viewer, ReportQueryDTO $query): array
    {
        if ($query->peopleIds === []) {
            return [];
        }

        $people     = User::query()->whereIn('id', $query->peopleIds)->get(['id', 'name', 'avatar', 'timezone']);
        $timezones  = $people->mapWithKeys(fn(User $person) => [$person->id => $person->resolvedTimezone()])->all();
        $projectIds = $query->projectIds ?? $query->visibleProjectIds;
        $blocks     = $this->periodBlocks($timezones, $query->window->startDate, $query->window->endDate, $projectIds);
        $usual      = $this->resolveUsualLevels->handle($timezones, $query->window->startDate, $projectIds);
        $screencast = $this->screencastMemberIds($viewer);

        $rows = $people->map(fn(User $person): BaselineRowDTO => $this->row(
            $person,
            $timezones[$person->id],
            $blocks[$person->id] ?? [],
            $usual[$person->id] ?? new UsualLevelDTO(userId: $person->id, usual: null, trackedDays: 0),
            $person->id === $viewer->id || isset($screencast[$person->id]),
        ))->all();

        usort($rows, fn(BaselineRowDTO $a, BaselineRowDTO $b): int => [$a->usual->usual === null, -count($a->flaggedPeriods), mb_strtolower($a->name)]
            <=> [$b->usual->usual === null, -count($b->flaggedPeriods), mb_strtolower($b->name)]);

        return $rows;
    }

    /**
     * The people whose Screencasts page the viewer can open, the same list the Screencasts member picker uses.
     *
     * @return array<int, true>
     */
    private function screencastMemberIds(User $viewer): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $members = $this->resolveVisibleMembers->handle($organization, $viewer, OrganizationPermission::ViewTeamScreencasts);

        return $members instanceof \Illuminate\Database\Eloquent\Collection ? array_fill_keys($members->modelKeys(), true) : [];
    }

    /**
     * @param array<int, string> $timezones
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, list<ActivityBlockDTO>> person id => blocks
     */
    private function periodBlocks(array $timezones, string $startDate, string $endDate, ?array $projectIds): array
    {
        $blocks = [];

        foreach (array_unique($timezones) as $timezone) {
            $group = array_filter($timezones, fn(string $candidate) => $candidate === $timezone);
            $from  = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $startDate . ' 00:00:00', $timezone);
            $to    = CarbonImmutable::createFromFormat('Y-m-d H:i:s', $endDate . ' 00:00:00', $timezone)->addDay();

            $blocks += $this->measureActivityBlocks->handle($group, $from->utc(), $to->utc(), $projectIds);
        }

        return $blocks;
    }

    /** @param list<ActivityBlockDTO> $blocks */
    private function row(User $person, string $timezone, array $blocks, UsualLevelDTO $usual, bool $canViewScreencasts): BaselineRowDTO
    {
        $periods      = $this->detectFlaggedPeriods->handle($blocks, $usual);
        $flaggedDates = array_flip(array_map(fn(FlaggedPeriodDTO $period) => $period->date, $periods));
        $days         = [];
        $activitySum  = 0;
        $minutes      = 0;

        foreach ($blocks as $block) {
            $days[$block->date] ??= ['sum' => 0, 'minutes' => 0];
            $days[$block->date]['sum'] += $block->activitySum;
            $days[$block->date]['minutes'] += $block->minutes;
            $activitySum += $block->activitySum;
            $minutes += $block->minutes;
        }

        ksort($days);

        return new BaselineRowDTO(
            userId: $person->id,
            name: $person->name,
            avatar: $person->avatar,
            timezone: $timezone,
            activity: $minutes > 0 ? (int) round($activitySum / $minutes) : null,
            usual: $usual,
            flaggedPeriods: $periods,
            days: array_map(
                fn(string $date, array $day): DailyActivityDTO => new DailyActivityDTO(
                    date: $date,
                    activity: (int) round($day['sum'] / $day['minutes']),
                    flagged: isset($flaggedDates[$date]),
                ),
                array_keys($days),
                $days,
            ),
            canViewScreencasts: $canViewScreencasts,
        );
    }
}
