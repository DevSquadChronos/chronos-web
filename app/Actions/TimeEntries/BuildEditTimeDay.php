<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Builders\TimeEntriesBuilder;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Http\Resources\TimeEntryRowResource;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * The viewed day of the Edit time page: its entries, summary, timeline, gaps and the entry carried in from the
 * previous day, limited to the projects the viewer may see.
 */
class BuildEditTimeDay
{
    private const int ENTRIES_PER_PAGE = 15;

    public function __construct(
        private readonly ResolveUnsyncedSeconds $resolveUnsyncedSeconds,
        private readonly ResolveManualSpans $resolveManualSpans,
    ) {}

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @param  ?int                                              $requestedPage the page asked for in the URL, null when none was asked
     * @param  ?int                                              $linkedEntryId the entry a link points to; its page opens when no page was asked
     * @return array{
     *     summary: array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string},
     *     entries: LengthAwarePaginator<int, array<mixed>>,
     *     notWorking: list<array{startedAt: string, endedAt: string, seconds: int}>,
     *     carriedOver: ?array{id: int, startedAt: string, endedAt: string, label: string, isPto: bool, previousDate: string},
     *     timeline: list<array{id: int, startedAt: string, endedAt: ?string, isManuallyAdjusted: bool, manualSpans: list<array{startedAt: string, endedAt: string}>, isPto: bool, label: string, countsTime: bool}>,
     * }
     */
    public function handle(TimeSubjectDTO $subject, array $window, ?int $requestedPage, ?int $linkedEntryId): array
    {
        $member = $subject->member;

        $day        = $this->day($member, $window, $subject);
        $page       = $this->pageToOpen($day, $requestedPage, $linkedEntryId);
        $entries    = $this->paginateEntries($member, $window, $page, $subject);
        $notWorking = $this->notWorkingRows($day, $this->dayOpensAt($member, $window, $subject), $window, $entries);
        $unsynced   = $this->resolveUnsyncedSeconds->handle($day);
        $carried    = $this->carriedEntry($member, $window, $subject);
        $ptoSeconds = $this->ptoSecondsWithin($day, $carried, $window);

        return [
            'summary'     => $this->summarize($day, $unsynced, $ptoSeconds),
            'entries'     => $this->entryRows($entries, $unsynced),
            'notWorking'  => $notWorking,
            'carriedOver' => $this->carriedOver($member, $carried),
            'timeline'    => $this->timeline($day),
        ];
    }

    /**
     * @param  LengthAwarePaginator<int, TimeEntry> $entries
     * @param  array<int, int>                      $unsynced
     * @return LengthAwarePaginator<int, array<mixed>>
     */
    private function entryRows(LengthAwarePaginator $entries, array $unsynced): LengthAwarePaginator
    {
        $actorIds = $entries
            ->getCollection()
            ->map(fn(TimeEntry $entry): array => [
                'actor' => $entry->getAttribute('latest_adjustment_user_id'),
                'owner' => $entry->user_id,
            ])
            ->filter(fn(array $pair): bool => $pair['actor'] !== null && (int) $pair['actor'] !== $pair['owner'])
            ->pluck('actor')
            ->unique()
            ->values();

        $names = $actorIds->isEmpty()
            ? collect()
            : User::query()->whereIn('id', $actorIds->all())->pluck('name', 'id');

        $entries->getCollection()->each(function (TimeEntry $entry) use ($names, $unsynced): void {
            $entry->setAttribute('unsynced_seconds', $unsynced[$entry->id] ?? 0);

            $actorId = $entry->getAttribute('latest_adjustment_user_id');

            $entry->setAttribute(
                'changed_by',
                $actorId === null || (int) $actorId === $entry->user_id || !$names->has($actorId)
                    ? null
                    : ['id' => (int) $actorId, 'name' => $names->get($actorId)]
            );
        });

        return $entries->through(fn(TimeEntry $entry): array => new TimeEntryRowResource($entry)->resolve());
    }

    private function visibleTo(TimeEntriesBuilder $query, TimeSubjectDTO $subject): TimeEntriesBuilder
    {
        return $query->when(
            $subject->restrictsProjects(),
            fn(TimeEntriesBuilder $query) => $query->whereIn('project_id', $subject->projectIds ?? [])
        );
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return Collection<int, TimeEntry>
     */
    private function day(User $member, array $window, TimeSubjectDTO $subject): Collection
    {
        return $this->visibleTo(
            TimeEntry::query()->forMemberDay($member->id, $window['from'], $window['to'])->with('project:id,name'),
            $subject,
        )->get(['id', 'project_id', 'started_at', 'ended_at', 'tracked_seconds', 'manually_adjusted_at', 'source', 'deleted_at']);
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @return LengthAwarePaginator<int, TimeEntry>
     */
    private function paginateEntries(User $member, array $window, int $page, TimeSubjectDTO $subject): LengthAwarePaginator
    {
        return $this->visibleTo(
            TimeEntry::query()
                ->with(['project', 'task'])
                ->withLatestAdjustment()
                ->forMemberDay($member->id, $window['from'], $window['to']),
            $subject,
        )
            ->paginate(self::ENTRIES_PER_PAGE, ['*'], 'page', $page)
            ->withQueryString();
    }

    /**
     * @param Collection<int, TimeEntry> $day
     */
    private function pageToOpen(Collection $day, ?int $requestedPage, ?int $linkedEntryId): int
    {
        $pages = max(1, (int) ceil($day->count() / self::ENTRIES_PER_PAGE));

        $asked = $requestedPage ?? $this->pageHolding($day, $linkedEntryId) ?? 1;

        return min(max(1, $asked), $pages);
    }

    /**
     * @param Collection<int, TimeEntry> $day
     */
    private function pageHolding(Collection $day, ?int $entryId): ?int
    {
        if ($entryId === null) {
            return null;
        }

        $position = $day->search(fn(TimeEntry $entry): bool => $entry->id === $entryId);

        return $position === false ? null : intdiv((int) $position, self::ENTRIES_PER_PAGE) + 1;
    }

    /**
     * @param  Collection<int, TimeEntry> $day
     * @param  array<int, int>            $unsynced
     * @param  int                        $ptoSeconds seconds of PTO that fall inside the viewed day
     * @return array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string}
     */
    private function summarize(Collection $day, array $unsynced, int $ptoSeconds): array
    {
        $worked = $day->reject(fn(TimeEntry $entry): bool => $entry->isPto() || $entry->hasNoCountedTime());
        $closed = $worked->filter(fn(TimeEntry $entry): bool => !$entry->isRunning());

        return [
            'trackedSeconds' => (int) $worked->sum('tracked_seconds') + array_sum($unsynced) + $ptoSeconds,
            'startedAt'      => $worked->min('started_at')?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $closed->max('ended_at')?->toIso8601ZuluString('millisecond'),
        ];
    }

    /**
     * Seconds of PTO inside the viewed day: a PTO entry that starts before midnight, or runs past it,
     * only counts for the part that falls inside this day.
     *
     * @param  Collection<int, TimeEntry>                        $day
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function ptoSecondsWithin(Collection $day, ?TimeEntry $carried, array $window): int
    {
        $pto = $day->filter(fn(TimeEntry $entry): bool => $entry->isPto());

        if ($carried instanceof TimeEntry && $carried->isPto()) {
            $pto->push($carried);
        }

        return $pto->sum(function (TimeEntry $entry) use ($window): int {
            if ($entry->ended_at === null) {
                return 0;
            }

            $start = $entry->started_at->max($window['from']);
            $end   = $entry->ended_at->min($window['to']);

            return $end->greaterThan($start) ? (int) $start->diffInSeconds($end) : 0;
        });
    }

    /**
     * @param  Collection<int, TimeEntry> $day
     * @return list<array{id: int, startedAt: string, endedAt: ?string, isManuallyAdjusted: bool, manualSpans: list<array{startedAt: string, endedAt: string}>, isPto: bool, label: string, countsTime: bool}>
     */
    private function timeline(Collection $day): array
    {
        $bands       = [];
        $manualSpans = $this->resolveManualSpans->handle($day);

        foreach ($day as $entry) {
            $bands[] = [
                'id'                 => $entry->id,
                'startedAt'          => $entry->started_at->toIso8601ZuluString('millisecond'),
                'endedAt'            => $entry->ended_at?->toIso8601ZuluString('millisecond'),
                'isManuallyAdjusted' => $entry->isManuallyAdjusted(),
                'manualSpans'        => $manualSpans[$entry->id] ?? [],
                'isPto'              => $entry->isPto(),
                'label'              => $entry->project->name ?? __('PTO'),
                'countsTime'         => !$entry->hasNoCountedTime(),
            ];
        }

        return $bands;
    }

    /**
     * @param array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function carriedEntry(User $member, array $window, TimeSubjectDTO $subject): ?TimeEntry
    {
        $entry = $this->visibleTo(
            TimeEntry::query()
                ->carriedInto($member->id, $window['from'], $window['to'])
                ->with('project:id,name'),
            $subject,
        )->first(['id', 'project_id', 'started_at', 'ended_at', 'source']);

        return $entry?->ended_at === null ? null : $entry;
    }

    /**
     * @return ?array{id: int, startedAt: string, endedAt: string, label: string, isPto: bool, previousDate: string}
     */
    private function carriedOver(User $member, ?TimeEntry $entry): ?array
    {
        if (!$entry instanceof TimeEntry || $entry->ended_at === null) {
            return null;
        }

        return [
            'id'           => $entry->id,
            'startedAt'    => $entry->started_at->toIso8601ZuluString('millisecond'),
            'endedAt'      => $entry->ended_at->toIso8601ZuluString('millisecond'),
            'label'        => $entry->project->name ?? __('PTO'),
            'isPto'        => $entry->isPto(),
            'previousDate' => $entry->started_at->setTimezone($member->resolvedTimezone())->toDateString(),
        ];
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     */
    private function dayOpensAt(User $member, array $window, TimeSubjectDTO $subject): CarbonImmutable
    {
        $format = new TimeEntry()->getDateFormat();

        $carriedOver = $this->visibleTo(
            TimeEntry::query()
                ->where('user_id', $member->id)
                ->where('started_at', '<', $window['from']->format($format))
                ->where('ended_at', '>', $window['from']->format($format)),
            $subject,
        )
            ->reorder()
            ->max('ended_at');

        return $carriedOver === null
            ? $window['from']
            : $window['from']->max(CarbonImmutable::parse($carriedOver, 'UTC'));
    }

    /**
     * @param  Collection<int, TimeEntry>          $day
     * @param  array{from: CarbonImmutable, to: CarbonImmutable} $window
     * @param  LengthAwarePaginator<int, TimeEntry> $entries
     * @return list<array{startedAt: string, endedAt: string, seconds: int}>
     */
    private function notWorkingRows(Collection $day, CarbonImmutable $opensAt, array $window, LengthAwarePaginator $entries): array
    {
        $closesAt = $window['to']->min(CarbonImmutable::now());
        $cursor   = $opensAt;

        /** @var array<int, array{startedAt: string, endedAt: string, seconds: int}> $before */
        $before = [];

        foreach ($day as $entry) {
            if ($entry->started_at->greaterThan($cursor)) {
                $before[$entry->id] = $this->notWorkingRow($cursor, $entry->started_at);
            }

            $endedAt = $entry->ended_at ?? $closesAt;

            if ($endedAt->greaterThan($cursor)) {
                $cursor = CarbonImmutable::instance($endedAt);
            }
        }

        $rows = [];

        foreach ($entries->items() as $entry) {
            if (isset($before[$entry->id])) {
                $rows[] = $before[$entry->id];
            }
        }

        if ($closesAt->greaterThan($cursor) && $entries->currentPage() >= $entries->lastPage()) {
            $rows[] = $this->notWorkingRow($cursor, $closesAt);
        }

        return $rows;
    }

    /**
     * @return array{startedAt: string, endedAt: string, seconds: int}
     */
    private function notWorkingRow(CarbonInterface $from, CarbonInterface $to): array
    {
        return [
            'startedAt' => $from->toIso8601ZuluString('millisecond'),
            'endedAt'   => $to->toIso8601ZuluString('millisecond'),
            'seconds'   => (int) $from->diffInSeconds($to),
        ];
    }
}
