<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Http\Requests\TimeEntries\UpdateDayRequest;
use App\Http\Requests\TimeEntries\UpdateTimezoneRequest;
use App\Http\Resources\TimeEntryRowResource;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class EditTimeController
{
    private const int MAX_ENTRIES = 500;

    public function index(ShowDayRequest $request): Response
    {
        /** @var User $member */
        $member = $request->user();

        $date   = $request->viewedDate();
        $window = $request->window();

        $request->session()->put(ShowDayRequest::SESSION_KEY, $date);

        /** @var Collection<int, TimeEntry> $entries */
        $entries = TimeEntry::query()
            ->with(['project', 'task'])
            ->forMemberDay($member->id, $window['from'], $window['to'])
            ->limit(self::MAX_ENTRIES)
            ->get();

        return Inertia::render('time/edit', [
            'date'               => $date,
            'timezone'           => $request->timezone(),
            'highlightedEntryId' => $this->highlightedEntryId($request, $entries),
            'summary'            => $this->summarize($entries),
            'entries'            => TimeEntryRowResource::collection($entries)->resolve(),
            'hasStoredTimezone'  => $member->timezone !== null,
        ]);
    }

    public function updateTimezone(UpdateTimezoneRequest $request): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();

        $member->update(['timezone' => $request->string('timezone')->toString()]);

        return back();
    }

    public function updateDay(UpdateDayRequest $request): RedirectResponse
    {
        $request->session()->put(ShowDayRequest::SESSION_KEY, $request->string('date')->toString());

        return back();
    }

    /**
     * @param  Collection<int, TimeEntry> $entries
     */
    private function highlightedEntryId(ShowDayRequest $request, Collection $entries): ?int
    {
        $requested = $request->highlightedEntryId();

        if ($requested === null) {
            return null;
        }

        return $entries->contains('id', $requested) ? $requested : null;
    }

    /**
     * @param  Collection<int, TimeEntry> $entries
     * @return array{trackedSeconds: int, startedAt: ?string, finishedAt: ?string}
     */
    private function summarize(Collection $entries): array
    {
        $closed = $entries->filter(fn(TimeEntry $entry): bool => !$entry->isRunning());

        return [
            'trackedSeconds' => (int) $entries->sum('tracked_seconds'),
            'startedAt'      => $entries->min('started_at')?->toIso8601ZuluString('millisecond'),
            'finishedAt'     => $closed->max('ended_at')?->toIso8601ZuluString('millisecond'),
        ];
    }
}
