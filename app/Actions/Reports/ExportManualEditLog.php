<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\ManualEditLogEntryDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportManualEditLog
{
    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    private const int CHUNK = 500;

    public function __construct(
        private readonly QueryManualEditLog $queryManualEditLog,
        private readonly BuildManualEditLogEntry $buildManualEditLogEntry,
        private readonly StreamCsvDownload $streamCsvDownload,
    ) {}

    public function handle(ReportQueryDTO $query): StreamedResponse
    {
        $timezone = $query->window->timezone;

        return $this->streamCsvDownload->handle(
            "chronos-edit-log-{$query->window->startDate}-{$query->window->endDate}.csv",
            self::header(),
            $this->queryManualEditLog->handle($query)
                ->lazy(self::CHUNK)
                ->chunk(self::CHUNK)
                ->flatMap(fn(LazyCollection $adjustments) => $this->rows($adjustments->collect(), $timezone)),
        );
    }

    /** @return list<string> */
    public static function header(): array
    {
        return [__('Day'), __('Person'), __('Changed at'), __('Change'), __('Before'), __('After'), __('Difference'), __('Changed by'), __('Reason')];
    }

    /**
     * @param Collection<int, TimeEntryAdjustment> $adjustments
     * @return list<list<string>>
     */
    private function rows(Collection $adjustments, string $timezone): array
    {
        $names = User::query()
            ->whereKey($adjustments->flatMap(fn(TimeEntryAdjustment $adjustment) => [$adjustment->user_id, $adjustment->getAttribute('entry_user_id')])->unique()->all())
            ->pluck('name', 'id')
            ->all();

        return array_values($adjustments
            ->map(fn(TimeEntryAdjustment $adjustment) => $this->row($this->buildManualEditLogEntry->handle($adjustment, $timezone, $names), $timezone))
            ->all());
    }

    /** @return list<string> */
    private function row(ManualEditLogEntryDTO $entry, string $timezone): array
    {
        return [
            $entry->day,
            $this->escapeFormula($entry->person),
            CarbonImmutable::parse($entry->changedAt)->setTimezone($timezone)->format('Y-m-d H:i'),
            $this->changeLabel($entry->type),
            $this->interval($entry->before, $timezone),
            $this->interval($entry->after, $timezone),
            $this->difference($entry->differenceSeconds),
            $this->escapeFormula($entry->changedBy),
            $this->escapeFormula($entry->reason),
        ];
    }

    private function changeLabel(string $type): string
    {
        return match ($type) {
            'added'   => __('Added'),
            'edited'  => __('Edited'),
            default   => __('Deleted'),
        };
    }

    /** @param ?array{startedAt: string, endedAt: ?string} $interval */
    private function interval(?array $interval, string $timezone): string
    {
        if ($interval === null) {
            return '';
        }

        $clock = fn(?string $instant) => $instant === null ? '—' : CarbonImmutable::parse($instant)->setTimezone($timezone)->format('H:i');

        return $clock($interval['startedAt']) . ' – ' . $clock($interval['endedAt']);
    }

    private function difference(int $seconds): string
    {
        $absolute = abs($seconds);

        return sprintf('%s%dh %dm', $seconds < 0 ? '-' : '+', intdiv($absolute, 3600), intdiv($absolute % 3600, 60));
    }

    private function escapeFormula(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
