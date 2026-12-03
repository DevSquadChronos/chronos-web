<?php

declare(strict_types = 1);

namespace App\Actions\Security;

use App\Actions\TimeEntries\ResolveVisibleMembers;
use App\DTO\Security\SecurityFiltersDTO;
use App\Enums\SuspiciousActivityPattern;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use App\Models\UsbDeviceEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Str;

class ListSecurityEvents
{
    public function __construct(private readonly ResolveVisibleMembers $resolveVisibleMembers) {}

    private const int PER_PAGE = 25;

    private const array BYTE_UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

    /**
     * One page of the filtered events with their details. A page past the end falls back to the last page. The
     * device and git remote reports behind the page are fetched in one query each.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function handle(SecurityFiltersDTO $filters, User $viewer): LengthAwarePaginator
    {
        $query = SuspiciousActivityEvent::query()
            ->with(['user', 'statusChangedBy', 'triggers'])
            ->forSecurityListing($filters)
            ->sortedBy($filters->sort, $filters->direction);

        $events = $query->clone()->paginate(self::PER_PAGE);

        if ($events->isEmpty() && $events->currentPage() > 1) {
            $events = $query->paginate(self::PER_PAGE, ['*'], 'page', $events->lastPage());
        }

        /** @var Collection<int, SuspiciousActivityEvent> $pageEvents */
        $pageEvents = $events->getCollection();
        $usbDevices = $this->usbDevices($pageEvents);
        $gitRemotes = $this->gitRemotes($pageEvents);

        /** @var Organization $organization */
        $organization   = tenant();
        $visibleMembers = $this->resolveVisibleMembers->handle($organization, $viewer)?->pluck('id')->all() ?? [];

        return $events
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn(SuspiciousActivityEvent $event) => $this->row($event, $viewer, $usbDevices, $gitRemotes, $visibleMembers));
    }

    /**
     * @param SupportCollection<string, UsbDeviceEvent> $usbDevices
     * @param SupportCollection<string, GitRemoteEvent> $gitRemotes
     * @param array<int, int> $visibleMembers
     * @return array<string, mixed>
     */
    private function row(SuspiciousActivityEvent $event, User $viewer, SupportCollection $usbDevices, SupportCollection $gitRemotes, array $visibleMembers): array
    {
        $reportKey = $this->reportKey($event);

        return [
            'id'              => $event->id,
            'startedAt'       => $event->started_at->utc()->toIso8601String(),
            'severity'        => strtolower($event->severity->name),
            'type'            => $event->securityType()->value,
            'title'           => $event->title(),
            'person'          => ['id' => $event->user->id, 'name' => $event->user->name, 'avatar' => $event->user->avatar],
            'status'          => $event->status->value,
            'occurrences'     => $event->occurrences,
            'lastOccurredAt'  => $event->last_occurred_at->utc()->toIso8601String(),
            'statusChangedBy' => $event->statusChangedBy?->name,
            'statusChangedAt' => $event->status_changed_at?->utc()->toIso8601String(),
            'computer'        => null,
            'details'         => match ($event->pattern) {
                SuspiciousActivityPattern::SuspiciousCommand  => $this->commandDetails($event),
                SuspiciousActivityPattern::ExternalDevice     => $this->deviceDetails($usbDevices->get($reportKey)),
                SuspiciousActivityPattern::GitRemoteChanged   => $this->gitRemoteDetails($gitRemotes->get($reportKey)),
                SuspiciousActivityPattern::ArtificialActivity => $this->reportedDetails($this->earliestTrigger($event)->details ?? []),
            },
            'day' => in_array($event->user_id, $visibleMembers, true)
                ? ['member' => $event->user_id, 'date' => $event->started_at->setTimezone($event->user->resolvedTimezone())->toDateString()]
                : null,
            'canChangeStatus' => $event->user_id !== $viewer->id,
        ];
    }

    /**
     * The trigger whose rule gave the event its title and severity, so a merged "history cleared" and "Chronos
     * stopped" incident shows the Chronos command.
     *
     * @return list<array{label: string, value: string}>
     */
    private function commandDetails(SuspiciousActivityEvent $event): array
    {
        $trigger = $event->triggers->first(fn(SuspiciousActivityOccurrence $occurrence) => $event->command_rule !== null && ($occurrence->details['rule'] ?? null) === $event->command_rule->value)
            ?? $this->earliestTrigger($event);

        $details = $trigger->details ?? [];

        return $this->withoutBlanks([
            ['label' => __('Rule'), 'value' => $event->command_rule?->label() ?? $details['rule'] ?? null],
            ['label' => __('Command'), 'value' => $details['command'] ?? null],
            ...$this->reportedDetails(array_diff_key($details, ['rule' => true, 'command' => true])),
        ]);
    }

    /** @return list<array{label: string, value: string}> */
    private function deviceDetails(?UsbDeviceEvent $device): array
    {
        if (!$device instanceof UsbDeviceEvent) {
            return [];
        }

        return $this->withoutBlanks([
            ['label' => __('Device'), 'value' => $device->volume_name ?? $device->model ?? $device->vendor ?? $device->device_identifier],
            ['label' => __('Vendor and model'), 'value' => trim("{$device->vendor} {$device->model}")],
            ['label' => __('Volume name'), 'value' => $device->volume_name],
            ['label' => __('Capacity'), 'value' => $device->capacity_bytes === null ? null : $this->bytes($device->capacity_bytes)],
            ['label' => __('File system'), 'value' => $device->filesystem],
        ]);
    }

    /** @return list<array{label: string, value: string}> */
    private function gitRemoteDetails(?GitRemoteEvent $remote): array
    {
        if (!$remote instanceof GitRemoteEvent) {
            return [];
        }

        return $this->withoutBlanks([
            ['label' => __('Change'), 'value' => $remote->action->label()],
            ['label' => __('Repository'), 'value' => $remote->repository_path],
            ['label' => __('Remote'), 'value' => $remote->remote_name],
            ['label' => __('New address'), 'value' => $remote->url],
            ['label' => __('Previous address'), 'value' => $remote->previous_url],
        ]);
    }

    /**
     * @param array<string, string|null> $details
     * @return list<array{label: string, value: string}>
     */
    private function reportedDetails(array $details): array
    {
        return $this->withoutBlanks(array_map(
            fn(string $key, ?string $value) => ['label' => $this->reportedLabel($key), 'value' => $value],
            array_keys($details),
            array_values($details),
        ));
    }

    /** The label of a detail the desktop app reported: known keys are translated, anything else is shown as sent. */
    private function reportedLabel(string $key): string
    {
        return match ($key) {
            'input_type'       => __('Input type'),
            'duration_seconds' => __('Duration seconds'),
            default            => Str::ucfirst(str_replace('_', ' ', $key)),
        };
    }

    /**
     * @param list<array{label: string, value: ?string}> $details
     * @return list<array{label: string, value: string}>
     */
    private function withoutBlanks(array $details): array
    {
        /** @var list<array{label: string, value: string}> */
        return array_values(array_filter($details, fn(array $detail) => $detail['value'] !== null && $detail['value'] !== ''));
    }

    private function earliestTrigger(SuspiciousActivityEvent $event): ?SuspiciousActivityOccurrence
    {
        return $event->triggers->sortBy('occurred_at')->first();
    }

    private function reportKey(SuspiciousActivityEvent $event): string
    {
        return "{$event->user_id}:{$this->earliestTrigger($event)?->client_event_id}";
    }

    /**
     * @param Collection<int, SuspiciousActivityEvent> $events
     * @return SupportCollection<string, UsbDeviceEvent>
     */
    private function usbDevices(Collection $events): SupportCollection
    {
        $clientEventIds = $this->clientEventIds($events, SuspiciousActivityPattern::ExternalDevice);

        return $clientEventIds === [] ? collect() : UsbDeviceEvent::query()
            ->whereIn('client_event_id', $clientEventIds)
            ->get()
            ->keyBy(fn(UsbDeviceEvent $device) => "{$device->user_id}:{$device->client_event_id}")
            ->toBase();
    }

    /**
     * @param Collection<int, SuspiciousActivityEvent> $events
     * @return SupportCollection<string, GitRemoteEvent>
     */
    private function gitRemotes(Collection $events): SupportCollection
    {
        $clientEventIds = $this->clientEventIds($events, SuspiciousActivityPattern::GitRemoteChanged);

        return $clientEventIds === [] ? collect() : GitRemoteEvent::query()
            ->whereIn('client_event_id', $clientEventIds)
            ->get()
            ->keyBy(fn(GitRemoteEvent $remote) => "{$remote->user_id}:{$remote->client_event_id}")
            ->toBase();
    }

    /**
     * The client event ids behind the page's events of one pattern, to fetch their device or git remote reports in
     * one query.
     *
     * @param Collection<int, SuspiciousActivityEvent> $events
     * @return list<string>
     */
    private function clientEventIds(Collection $events, SuspiciousActivityPattern $pattern): array
    {
        return array_values($events
            ->filter(fn(SuspiciousActivityEvent $event) => $event->pattern === $pattern)
            ->map(fn(SuspiciousActivityEvent $event) => $this->earliestTrigger($event)?->client_event_id)
            ->filter()
            ->all());
    }

    private function bytes(int $bytes): string
    {
        $value = (float) $bytes;
        $unit  = 0;

        while ($value >= 1000 && $unit < count(self::BYTE_UNITS) - 1) {
            $value /= 1000;
            $unit++;
        }

        return number_format($value, $unit === 0 || $value >= 10 ? 0 : 1) . ' ' . self::BYTE_UNITS[$unit];
    }
}
