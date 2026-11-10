<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Screencasts\DeleteScreencasts;
use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Enums\OrganizationPermission;
use App\Http\Requests\DeleteScreencastsRequest;
use App\Http\Requests\ShowScreencastsRequest;
use App\Http\Resources\CaptureResource;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ScreencastsController
{
    use AuthorizesRequests;

    public function index(ShowScreencastsRequest $request, ResolveVisibleMembers $resolveVisibleMembers): Response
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

        $members = $this->memberOptions($resolveVisibleMembers, $organization, $actor);

        $inRange = Screenshot::query()
            ->whereHas('timeEntry', fn($query) => $query
                ->where('user_id', $subject->member->id)
                ->when(
                    $subject->restrictsProjects(),
                    fn($query) => $query->whereIn('project_id', $subject->projectIds ?? []),
                ))
            ->where('captured_at', '>=', $captureStart)
            ->where('captured_at', '<', $captureEnd);

        $captures = $inRange->clone()
            ->with('timeEntry')
            ->when($tab === 'low_activity', fn($query) => $query->lowActivity())
            ->orderByDesc('captured_at')
            ->orderBy('display_index')
            ->orderBy('id')
            ->paginate(60, ['*'], 'page', (int) $request->integer('page', 1))
            ->withQueryString();

        return Inertia::render('screencasts/index', [
            'members'                  => $members,
            'selectedMemberId'         => $subject->member->id,
            'viewerId'                 => $actor->id,
            'viewingSelf'              => $subject->isSelf,
            'canDeleteForViewedMember' => $subject->canWrite && $this->canDeleteCaptures($actor, $captures->first()),
            'view'                     => $request->view(),
            'rangeStart'               => $rangeStart->setTimezone($timezone)->toDateString(),
            'rangeEnd'                 => $rangeEnd->setTimezone($timezone)->subDay()->toDateString(),
            'timeWindow'               => $request->timeWindow(),
            'maxRangeDays'             => 45,
            'tab'                      => $tab,
            'filterCounts'             => [
                'all'         => $inRange->count(),
                'lowActivity' => $inRange->clone()->lowActivity()->count(),
            ],
            'captures'          => $captures->through(fn(Screenshot $screenshot): array => new CaptureResource($screenshot)->resolve()),
            'timezone'          => $timezone,
            'hasStoredTimezone' => $actor->timezone !== null,
        ]);
    }

    public function destroy(DeleteScreencastsRequest $request, DeleteScreencasts $deleteScreencasts): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteScreencasts->handle($actor, $request->subjectMember(), $request->array('ids'));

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
            'isDeactivated' => $member->pivot->deactivated_at !== null,
        ];

        return [
            'active' => $visible
                ->filter(fn(User $member): bool => $member->pivot->deactivated_at === null)
                ->map($toOption)
                ->values()
                ->all(),
            'deactivated' => $visible
                ->filter(fn(User $member): bool => $member->pivot->deactivated_at !== null)
                ->map($toOption)
                ->values()
                ->all(),
        ];
    }
}
