<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Screencasts\DeleteScreencasts;
use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\Http\Requests\DeleteScreencastsRequest;
use App\Http\Requests\ShowScreencastsRequest;
use App\Http\Resources\CaptureResource;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ScreencastsController
{
    public function index(ShowScreencastsRequest $request, ResolveVisibleMembers $resolveVisibleMembers): Response
    {
        $subject = $request->subject();

        /** @var User $actor */
        $actor = $request->user();

        /** @var Organization $organization */
        $organization = tenant();

        $timezone                = $request->timezone();
        [$rangeStart, $rangeEnd] = $request->resolvedRange($timezone);

        $tab = $request->tab();

        $inRange = Screenshot::query()
            ->whereHas('timeEntry', fn($query) => $query->where('user_id', $subject->member->id))
            ->whereBetween('captured_at', [$rangeStart, $rangeEnd]);

        $captures = $inRange->clone()
            ->when($tab === 'low_activity', fn($query) => $query->lowActivity())
            ->orderByDesc('captured_at')
            ->orderBy('display_index')
            ->orderBy('id')
            ->paginate(60, ['*'], 'page', (int) $request->integer('page', 1))
            ->withQueryString();

        return Inertia::render('screencasts/index', [
            'members'                  => $this->memberOptions($resolveVisibleMembers, $organization, $actor),
            'selectedMemberId'         => $subject->member->id,
            'viewingSelf'              => $subject->isSelf,
            'canDeleteForViewedMember' => $subject->canWrite,
            'view'                     => $request->view(),
            'rangeStart'               => $rangeStart->setTimezone($timezone)->toDateString(),
            'rangeEnd'                 => $rangeEnd->setTimezone($timezone)->subDay()->toDateString(),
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

    public function show(Screenshot $screenshot): StreamedResponse
    {
        $screenshot->loadMissing('timeEntry');

        Gate::authorize('view', $screenshot);

        return Storage::disk((string) $screenshot->disk)->response((string) $screenshot->path);
    }

    public function destroy(DeleteScreencastsRequest $request, DeleteScreencasts $deleteScreencasts): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $deleteScreencasts->handle($actor, $request->subjectMember(), $request->ids());

        return back();
    }

    /**
     * @return ?array{
     *     active: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     *     deactivated: array<int, array{id: int, name: string, avatar: ?string, isDeactivated: bool}>,
     * }
     */
    private function memberOptions(ResolveVisibleMembers $resolveVisibleMembers, Organization $organization, User $actor): ?array
    {
        $visible = $resolveVisibleMembers->handle($organization, $actor);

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
