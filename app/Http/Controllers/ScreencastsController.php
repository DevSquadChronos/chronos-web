<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Screencasts\DeleteScreencasts;
use App\Actions\Screencasts\RestoreScreencasts;
use App\Actions\Screencasts\SummarizeCaptures;
use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Enums\OrganizationPermission;
use App\Enums\ScreencastTab;
use App\Http\Requests\DeleteScreencastsRequest;
use App\Http\Requests\RestoreScreencastsRequest;
use App\Http\Requests\ShowScreencastsRequest;
use App\Http\Resources\CaptureResource;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class ScreencastsController
{
    use AuthorizesRequests;

    public function index(ShowScreencastsRequest $request, ResolveVisibleMembers $resolveVisibleMembers, SummarizeCaptures $summarizeCaptures): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $requestedMember = $request->integer('member');

        if ($requestedMember > 0 && $requestedMember !== $actor->id) {
            $this->authorize('viewTeam', Screenshot::class);
        }

        $subject = $request->subject();

        /** @var Organization $organization */
        $organization = tenant();

        $timezone                    = $request->timezone();
        [$rangeStart, $rangeEnd]     = $request->resolvedRange($timezone);
        [$captureStart, $captureEnd] = $request->captureRange($timezone);

        $tab = $request->tab();

        $summary = $summarizeCaptures->handle($subject, $captureStart, $captureEnd, $timezone);

        $captures = Screenshot::query()
            ->select([
                'id', 'time_entry_id', 'captured_at', 'display_index', 'disk', 'path', 'thumbnail_path',
                'keyboard_activity_percent', 'mouse_activity_percent', 'duration_seconds', 'keystrokes', 'mouse_movements',
            ])
            ->capturedBy($subject->member->id, $subject->projectIds)
            ->capturedBetween($captureStart, $captureEnd)
            ->with('timeEntry:id,user_id,project_id,started_at,ended_at,tracked_seconds')
            ->when($tab === ScreencastTab::LowActivity, fn(Builder $query): Builder => $query->lowActivity())
            ->orderByDesc('captured_at')
            ->orderBy('display_index')
            ->orderBy('id')
            ->paginate(60, page: $request->integer('page', 1), total: $tab === ScreencastTab::LowActivity ? $summary['lowActivity'] : $summary['all'])
            ->withQueryString();

        return Inertia::render('screencasts/index', [
            'members'                  => fn(): ?array => $this->memberOptions($resolveVisibleMembers, $organization, $actor),
            'memberName'               => $subject->member->name,
            'selectedMemberId'         => $subject->member->id,
            'viewerId'                 => $actor->id,
            'viewingSelf'              => $subject->isSelf,
            'canDeleteForViewedMember' => $subject->canWrite && $this->canDeleteCaptures($actor, $captures->first()),
            'view'                     => $request->view()->value,
            'rangeStart'               => $rangeStart->setTimezone($timezone)->toDateString(),
            'rangeEnd'                 => $rangeEnd->setTimezone($timezone)->subDay()->toDateString(),
            'timeWindow'               => $request->timeWindow(),
            'maxRangeDays'             => 45,
            'tab'                      => $tab->value,
            'filterCounts'             => [
                'all'         => $summary['all'],
                'lowActivity' => $summary['lowActivity'],
            ],
            'trackedSeconds' => (int) TimeEntry::query()
                ->where('user_id', $subject->member->id)
                ->where('started_at', '>=', $rangeStart)
                ->where('started_at', '<', $rangeEnd)
                ->when($subject->restrictsProjects(), fn(Builder $query): Builder => $query->whereIn('project_id', $subject->projectIds ?? []))
                ->sum('tracked_seconds'),
            'activityPeaks' => $summary['peaks'],
            'captures'      => $captures->through(function (Screenshot $screenshot) use ($rangeStart, $rangeEnd): array {
                $resource = new CaptureResource($screenshot);

                return [
                    ...$resource->resolve(),
                    'imageUrl'                => $resource->imageUrl(),
                    'timeEntryId'             => $screenshot->time_entry_id,
                    'timeEntryTrackedSeconds' => $screenshot->timeEntry->tracked_seconds,
                    'timeEntryRunning'        => $screenshot->timeEntry->isRunning(),
                    'timeEntryInPeriod'       => $screenshot->timeEntry->started_at->gte($rangeStart) && $screenshot->timeEntry->started_at->lt($rangeEnd),
                ];
            }),
            'timezone'          => $timezone,
            'hasStoredTimezone' => !is_null($actor->timezone),
        ]);
    }

    public function destroy(DeleteScreencastsRequest $request, DeleteScreencasts $deleteScreencasts): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<int, int> $ids */
        $ids = $request->validated('ids');

        Inertia::flash('screencastsDeleted', $deleteScreencasts->handle($actor, $request->subjectMember(), $ids));

        return back();
    }

    /**
     * @throws Throwable
     */
    public function restore(RestoreScreencastsRequest $request, RestoreScreencasts $restoreScreencasts): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        /** @var array<int, int> $ids */
        $ids = $request->validated('ids');

        $count = $restoreScreencasts->handle($actor, $request->subjectMember(), $ids);

        if ($count > 0) {
            Inertia::flash('toast', [
                'type'    => 'success',
                'message' => trans_choice('{1} :count screencast restored.|[2,*] :count screencasts restored.', $count, ['count' => $count]),
            ]);
        }

        return back();
    }

    private function canDeleteCaptures(User $actor, ?Screenshot $firstCapture): bool
    {
        return $firstCapture instanceof Screenshot && $actor->can('delete', $firstCapture);
    }

    /**
     * @return ?array{
     *     active: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     *     deactivated: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     * }
     */
    private function memberOptions(ResolveVisibleMembers $resolveVisibleMembers, Organization $organization, User $actor): ?array
    {
        $visible = $resolveVisibleMembers->handle($organization, $actor, OrganizationPermission::ViewTeamScreencasts);

        if (!$visible instanceof Collection) {
            return null;
        }

        $toOption = fn(User $member): array => [
            'id'            => $member->id,
            'name'          => $member->name,
            'avatar'        => $member->avatar,
            'isDeactivated' => !is_null($member->pivot->deactivated_at),
        ];

        return [
            'active' => $visible
                ->filter(fn(User $member): bool => is_null($member->pivot->deactivated_at))
                ->map($toOption)
                ->values()
                ->all(),
            'deactivated' => $visible
                ->filter(fn(User $member): bool => !is_null($member->pivot->deactivated_at))
                ->map($toOption)
                ->values()
                ->all(),
        ];
    }
}
