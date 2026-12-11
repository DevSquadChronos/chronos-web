<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\GitRemoteEvent;
use App\Models\SuspiciousActivityEvent;
use App\Models\UsbDeviceEvent;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;

/**
 * Suspicious activity events of the people in scope that started inside the period, newest first, one page at a
 * time. Uses the same events and scope as the suspicious activity report, so the list and its counts always match.
 * Each item is described by its earliest trigger: its own details, or the USB or git remote report it came from,
 * matched by person and client event id.
 *
 * @phpstan-type SecurityItem array{id: int, userId: int, name: string, pattern: string, action: string, startedAt: string, occurrences: int, computerName: string|null, details: array<string, string|int|null>}
 */
class ListSecurityItems
{
    private const int PER_PAGE = 10;

    private const string PAGE_NAME = 'securityItemsPage';

    /**
     * @return LengthAwarePaginator<int, SecurityItem>
     */
    public function handle(CompanyDashboardQueryDTO $query): LengthAwarePaginator
    {
        $events = SuspiciousActivityEvent::query()
            ->forPeopleBetween($query->userIds, $query->window->from, $query->window->to)
            ->with(['user:id,name', 'firstTrigger'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: self::PAGE_NAME);

        /** @var Collection<int, SuspiciousActivityEvent> $page */
        $page       = new Collection($events->items());
        $usbDevices = $this->usbDevices($page);
        $gitRemotes = $this->gitRemotes($page);

        return $events->through(fn(SuspiciousActivityEvent $event) => $this->item($event, $usbDevices, $gitRemotes));
    }

    /**
     * @param SupportCollection<string, UsbDeviceEvent> $usbDevices
     * @param SupportCollection<string, GitRemoteEvent> $gitRemotes
     *
     * @return SecurityItem
     */
    private function item(SuspiciousActivityEvent $event, SupportCollection $usbDevices, SupportCollection $gitRemotes): array
    {
        return [
            'id'           => $event->id,
            'userId'       => $event->user_id,
            'name'         => $event->user->name,
            'pattern'      => $event->pattern->value,
            'action'       => $event->pattern->action(),
            'startedAt'    => $event->started_at->utc()->toIso8601ZuluString(),
            'occurrences'  => $event->occurrences,
            'computerName' => $event->firstTrigger?->computer_name,
            'details'      => match ($event->pattern) {
                SuspiciousActivityPattern::ExternalDevice     => $this->externalDeviceDetails($usbDevices->get($this->sourceKey($event))),
                SuspiciousActivityPattern::SuspiciousCommand  => $this->suspiciousCommandDetails($event),
                SuspiciousActivityPattern::ArtificialActivity => $this->artificialActivityDetails($event),
                SuspiciousActivityPattern::GitRemoteChanged   => $this->gitRemoteDetails($gitRemotes->get($this->sourceKey($event))),
            },
        ];
    }

    /**
     * The USB reports behind the page's external device events, keyed by person and client event id.
     *
     * @param Collection<int, SuspiciousActivityEvent> $events
     *
     * @return SupportCollection<string, UsbDeviceEvent>
     */
    private function usbDevices(Collection $events): SupportCollection
    {
        $sources = $this->sourcesFor($events, SuspiciousActivityPattern::ExternalDevice);

        if ($sources->isEmpty()) {
            return collect();
        }

        return UsbDeviceEvent::query()
            ->whereIn('user_id', $sources->pluck('user_id')->unique()->all())
            ->whereIn('client_event_id', $sources->pluck('client_event_id')->unique()->all())
            ->get()
            ->keyBy(fn(UsbDeviceEvent $device) => "{$device->user_id}:{$device->client_event_id}")
            ->toBase();
    }

    /**
     * The git remote reports behind the page's git remote events, keyed by person and client event id.
     *
     * @param Collection<int, SuspiciousActivityEvent> $events
     *
     * @return SupportCollection<string, GitRemoteEvent>
     */
    private function gitRemotes(Collection $events): SupportCollection
    {
        $sources = $this->sourcesFor($events, SuspiciousActivityPattern::GitRemoteChanged);

        if ($sources->isEmpty()) {
            return collect();
        }

        return GitRemoteEvent::query()
            ->whereIn('user_id', $sources->pluck('user_id')->unique()->all())
            ->whereIn('client_event_id', $sources->pluck('client_event_id')->unique()->all())
            ->get()
            ->keyBy(fn(GitRemoteEvent $remote) => "{$remote->user_id}:{$remote->client_event_id}")
            ->toBase();
    }

    /**
     * Person and client event id of the first trigger of each event of the pattern that has one.
     *
     * @param Collection<int, SuspiciousActivityEvent> $events
     *
     * @return SupportCollection<int, array{user_id: int, client_event_id: string}>
     */
    private function sourcesFor(Collection $events, SuspiciousActivityPattern $pattern): SupportCollection
    {
        return $events
            ->toBase()
            ->filter(fn(SuspiciousActivityEvent $event) => $event->pattern === $pattern && $event->firstTrigger?->client_event_id)
            ->map(fn(SuspiciousActivityEvent $event) => [
                'user_id'         => $event->user_id,
                'client_event_id' => $event->firstTrigger->client_event_id,
            ])
            ->values();
    }

    private function sourceKey(SuspiciousActivityEvent $event): string
    {
        return "{$event->user_id}:{$event->firstTrigger?->client_event_id}";
    }

    /** @return array{deviceName: string|null, deviceType: string} */
    private function externalDeviceDetails(?UsbDeviceEvent $device): array
    {
        return [
            'deviceName' => $device === null ? null : ($device->volume_name ?? $device->model ?? $device->vendor ?? $device->device_identifier),
            'deviceType' => __('USB storage'),
        ];
    }

    /** @return array{command: string|null} */
    private function suspiciousCommandDetails(SuspiciousActivityEvent $event): array
    {
        return ['command' => $event->firstTrigger?->details['command'] ?? null];
    }

    /** @return array{durationSeconds: int|null, inputType: string|null} */
    private function artificialActivityDetails(SuspiciousActivityEvent $event): array
    {
        $details  = $event->firstTrigger->details ?? [];
        $duration = $details['duration_seconds'] ?? null;

        return [
            'durationSeconds' => $duration === null ? null : (int) $duration,
            'inputType'       => $details['input_type'] ?? null,
        ];
    }

    /** @return array{repository: string|null, remoteName: string|null, gitAction: string|null, url: string|null, previousUrl: string|null} */
    private function gitRemoteDetails(?GitRemoteEvent $remote): array
    {
        return [
            'repository'  => $remote?->repository_path,
            'remoteName'  => $remote?->remote_name,
            'gitAction'   => $remote?->action->value,
            'url'         => $remote?->url,
            'previousUrl' => $remote?->previous_url,
        ];
    }
}
