<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Actions\Import;

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use Illuminate\Support\Facades\Cache;

/**
 * What an import batch did, kept in the cache while it runs and saved on the connection when it ends.
 * Counts are atomic increments; the skipped and failed item lists keep the first {@see self::ITEM_LIMIT} rows.
 * A skipped or failed item is counted once, so a retried job that meets the same record again does not inflate the report.
 */
final readonly class TimeDoctorImportReport
{
    public const int ITEM_LIMIT = 100;

    private const int TTL_SECONDS = 259200;

    public function __construct(private string $batchId) {}

    /** Notes which entity the batch is working on, which is also the phase the page shows. */
    public function working(TimeDoctorImportEntity $entity): void
    {
        Cache::put("time-doctor-import:{$this->batchId}:working", $entity->value, self::TTL_SECONDS);
    }

    public function currentEntity(): ?TimeDoctorImportEntity
    {
        $value = Cache::get("time-doctor-import:{$this->batchId}:working");

        return is_string($value) ? TimeDoctorImportEntity::tryFrom($value) : null;
    }

    public function record(TimeDoctorImportEntity $entity, TimeDoctorRecordOutcome $outcome): void
    {
        match ($outcome) {
            TimeDoctorRecordOutcome::Created   => $this->increment($entity, 'created'),
            TimeDoctorRecordOutcome::Updated   => $this->increment($entity, 'updated'),
            TimeDoctorRecordOutcome::Unchanged => null,
        };
    }

    /** @param array<string, mixed> $context */
    public function skip(TimeDoctorImportEntity $entity, string $externalId, string $reason, array $context = []): void
    {
        if (!$this->isFirstSighting('skipped', $entity, $externalId, $reason, $context)) {
            return;
        }

        $this->increment($entity, 'skipped');
        $this->addItem('skipped', $entity, $externalId, $reason, $context);
    }

    /** @param array<string, mixed> $context */
    public function fail(TimeDoctorImportEntity $entity, string $externalId, string $reason, array $context = []): void
    {
        if (!$this->isFirstSighting('failed', $entity, $externalId, $reason, $context)) {
            return;
        }

        $this->increment($entity, 'failed');
        $this->addItem('failed', $entity, $externalId, $reason, $context);
    }

    /**
     * @return array{
     *     counts: array<string, array{created: int, updated: int, skipped: int, failed: int}>,
     *     skipped: array{items: list<array<string, mixed>>, total: int},
     *     failed: array{items: list<array<string, mixed>>, total: int}
     * }
     */
    public function snapshot(): array
    {
        $counts = [];

        foreach (TimeDoctorImportEntity::cases() as $entity) {
            $counts[$entity->value] = [
                'created' => $this->count($entity, 'created'),
                'updated' => $this->count($entity, 'updated'),
                'skipped' => $this->count($entity, 'skipped'),
                'failed'  => $this->count($entity, 'failed'),
            ];
        }

        return [
            'counts'  => $counts,
            'skipped' => $this->list('skipped', $counts),
            'failed'  => $this->list('failed', $counts),
        ];
    }

    /** @param array<string, mixed> $context */
    private function isFirstSighting(string $outcome, TimeDoctorImportEntity $entity, string $externalId, string $reason, array $context): bool
    {
        $fingerprint = hash('xxh128', serialize([$entity->value, $externalId, $reason, $context]));

        return Cache::add("time-doctor-import:{$this->batchId}:{$outcome}:seen:{$fingerprint}", true, self::TTL_SECONDS);
    }

    private function count(TimeDoctorImportEntity $entity, string $outcome): int
    {
        return (int) Cache::get($this->countKey($entity, $outcome), 0);
    }

    private function increment(TimeDoctorImportEntity $entity, string $outcome): void
    {
        $key = $this->countKey($entity, $outcome);

        Cache::add($key, 0, self::TTL_SECONDS);
        Cache::increment($key);
    }

    /** @param array<string, mixed> $context */
    private function addItem(string $outcome, TimeDoctorImportEntity $entity, string $externalId, string $reason, array $context): void
    {
        Cache::lock($this->itemsKey($outcome) . ':lock', 10)->block(5, function () use ($outcome, $entity, $externalId, $reason, $context): void {
            /** @var list<array<string, mixed>> $items */
            $items = Cache::get($this->itemsKey($outcome), []);

            if (count($items) >= self::ITEM_LIMIT) {
                return;
            }

            $items[] = ['entity' => $entity->value, 'externalId' => $externalId, 'reason' => $reason, ...$context];

            Cache::put($this->itemsKey($outcome), $items, self::TTL_SECONDS);
        });
    }

    /**
     * @param array<string, array<string, int>> $counts
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    private function list(string $outcome, array $counts): array
    {
        /** @var list<array<string, mixed>> $items */
        $items = Cache::get($this->itemsKey($outcome), []);

        return ['items' => $items, 'total' => array_sum(array_column($counts, $outcome))];
    }

    private function countKey(TimeDoctorImportEntity $entity, string $outcome): string
    {
        return "time-doctor-import:{$this->batchId}:{$entity->value}:{$outcome}";
    }

    private function itemsKey(string $outcome): string
    {
        return "time-doctor-import:{$this->batchId}:{$outcome}:items";
    }
}
