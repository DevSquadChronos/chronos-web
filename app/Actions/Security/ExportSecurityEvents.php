<?php

declare(strict_types = 1);

namespace App\Actions\Security;

use App\Actions\Reports\SanitizeCsvCell;
use App\Actions\Reports\StreamCsvDownload;
use App\DTO\Security\SecurityFiltersDTO;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportSecurityEvents
{
    private const int CHUNK = 500;

    public function __construct(
        private readonly StreamCsvDownload $streamCsvDownload,
        private readonly SanitizeCsvCell $sanitizeCsvCell,
    ) {}

    /**
     * Every event matching the page's filters, newest first whatever the page is sorted by. The command text stays
     * out: the title already names the rule, and the command is only shown on the page. The rows are read while the
     * response streams, after the tenant scope may have ended, so the organization is filtered explicitly.
     */
    public function handle(SecurityFiltersDTO $filters): StreamedResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        $timezone     = $filters->window->timezone;

        return $this->streamCsvDownload->handle(
            "chronos-security-events-{$filters->window->startDate}-{$filters->window->endDate}.csv",
            $this->header(),
            SuspiciousActivityEvent::query()
                ->where('suspicious_activity_events.organization_id', $organization->id)
                ->with(['user', 'statusChangedBy'])
                ->forSecurityListing($filters)
                ->orderByDesc('started_at')
                ->orderByDesc('id')
                ->lazy(self::CHUNK)
                ->map(fn(SuspiciousActivityEvent $event) => $this->row($event, $timezone)),
        );
    }

    /** @return list<string> */
    private function header(): array
    {
        return [__('Time'), __('Severity'), __('Type'), __('Event'), __('Person'), __('Status'), __('Computer'), __('Occurrences'), __('Status changed by'), __('Status changed at')];
    }

    /** @return list<string> */
    private function row(SuspiciousActivityEvent $event, string $timezone): array
    {
        return array_map($this->sanitizeCsvCell->handle(...), [
            $event->started_at->setTimezone($timezone)->format('Y-m-d H:i'),
            $event->severity->label(),
            $event->securityType()->label(),
            $event->title(),
            $event->user->name,
            $event->status->label(),
            '',
            (string) $event->occurrences,
            $event->statusChangedBy->name ?? '',
            $event->status_changed_at?->setTimezone($timezone)->format('Y-m-d H:i') ?? '',
        ]);
    }
}
