<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Security\ChangeSecurityEventStatus;
use App\Actions\Security\ExportSecurityEvents;
use App\Actions\Security\ListSecurityEvents;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventStatus;
use App\Enums\SuspiciousActivityPattern;
use App\Http\Requests\Security\IndexRequest;
use App\Http\Requests\Security\UpdateStatusRequest;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SecurityEventsController
{
    /**
     * History is encrypted because the rows carry command text, which must not stay readable in the browser after
     * logout. Every prop is a closure so partial reloads skip the others.
     */
    public function index(IndexRequest $request, ListSecurityEvents $listSecurityEvents): Response
    {
        $filters = $request->filters();

        Inertia::encryptHistory();

        return Inertia::render('security', [
            'events'     => fn() => $listSecurityEvents->handle($filters, $request->user()),
            'filters'    => fn() => $filters->toArray(),
            'typeCounts' => fn() => $this->typeCounts($filters->window),
            'summary'    => fn() => $this->summary(),
            'people'     => fn() => $this->people(),
            'timezone'   => $filters->window->timezone,
        ]);
    }

    public function export(IndexRequest $request, ExportSecurityEvents $exportSecurityEvents): StreamedResponse
    {
        return $exportSecurityEvents->handle($request->filters());
    }

    public function update(UpdateStatusRequest $request, SuspiciousActivityEvent $event, ChangeSecurityEventStatus $changeSecurityEventStatus): RedirectResponse
    {
        $status = $request->status();

        $changeSecurityEventStatus->handle($event, $status, $request->user());

        Inertia::flash('toast', ['type' => 'success', 'message' => $status->toastMessage()]);

        return back();
    }

    /**
     * Everyone with an event in the organization, including people who have since left it.
     *
     * @return array<int, array{value: string, label: string}>
     */
    private function people(): array
    {
        return User::query()
            ->whereIn('id', SuspiciousActivityEvent::query()->select('user_id'))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn(User $user) => ['value' => (string) $user->id, 'label' => $user->name])
            ->values()
            ->all();
    }

    /** @return array{all: int, command: int, device: int, pattern: int} */
    private function typeCounts(DashboardWindowDTO $window): array
    {
        $totals = SuspiciousActivityEvent::query()
            ->startedWithin($window)
            ->groupBy('pattern')
            ->toBase()
            ->selectRaw('pattern, COUNT(*) AS total')
            ->pluck('total', 'pattern');

        $counts = ['all' => 0, 'command' => 0, 'device' => 0, 'pattern' => 0];

        foreach ($totals as $pattern => $total) {
            $type = SuspiciousActivityPattern::from((string) $pattern)->securityType();

            $counts[$type->value] += (int) $total;
            $counts['all'] += (int) $total;
        }

        return $counts;
    }

    /** @return array{open: int, openHigh: int, lastEventAt: ?string} */
    private function summary(): array
    {
        $row = SuspiciousActivityEvent::query()
            ->toBase()
            ->selectRaw(
                'COALESCE(SUM(status = ?), 0) AS open_events, COALESCE(SUM(status = ? AND severity = ?), 0) AS open_high, MAX(started_at) AS last_event_at',
                [SecurityEventStatus::Open->value, SecurityEventStatus::Open->value, SecurityEventSeverity::High->value],
            )
            ->first();

        return [
            'open'        => (int) $row?->open_events,
            'openHigh'    => (int) $row?->open_high,
            'lastEventAt' => $row?->last_event_at === null ? null : CarbonImmutable::parse($row->last_event_at, 'UTC')->toIso8601String(),
        ];
    }
}
