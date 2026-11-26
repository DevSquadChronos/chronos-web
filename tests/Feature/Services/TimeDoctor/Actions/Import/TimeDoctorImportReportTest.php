<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorRecordOutcome;
use App\Services\TimeDoctor\Actions\Import\TimeDoctorImportReport;

test('the report counts created and updated records per entity and ignores unchanged ones', function (): void {
    $report = new TimeDoctorImportReport('batch-counts');

    $report->record(TimeDoctorImportEntity::User, TimeDoctorRecordOutcome::Created);
    $report->record(TimeDoctorImportEntity::User, TimeDoctorRecordOutcome::Created);
    $report->record(TimeDoctorImportEntity::User, TimeDoctorRecordOutcome::Updated);
    $report->record(TimeDoctorImportEntity::User, TimeDoctorRecordOutcome::Unchanged);

    expect($report->snapshot()['counts']['user'])->toEqual(['created' => 2, 'updated' => 1, 'skipped' => 0, 'failed' => 0])
        ->and($report->snapshot()['counts']['task']['created'])->toBe(0);
});

test('skipped and failed items keep their context and stop at the limit while the total keeps counting', function (): void {
    $report = new TimeDoctorImportReport('batch-items');

    $report->skip(TimeDoctorImportEntity::Task, 't1', 'Task has no project.', ['name' => 'Login']);

    foreach (range(1, TimeDoctorImportReport::ITEM_LIMIT + 3) as $index) {
        $report->fail(TimeDoctorImportEntity::Project, "p{$index}", 'Name already used by another project.');
    }

    $snapshot = $report->snapshot();

    expect($snapshot['skipped']['items'][0])->toBe(['entity' => 'task', 'externalId' => 't1', 'reason' => 'Task has no project.', 'name' => 'Login'])
        ->and($snapshot['skipped']['total'])->toBe(1)
        ->and($snapshot['failed']['items'])->toHaveCount(TimeDoctorImportReport::ITEM_LIMIT)
        ->and($snapshot['failed']['total'])->toBe(TimeDoctorImportReport::ITEM_LIMIT + 3);
});

test('the report remembers which entity the batch is working on and keeps batches apart', function (): void {
    $report = new TimeDoctorImportReport('batch-phase');
    $report->working(TimeDoctorImportEntity::Task);

    expect($report->currentEntity())->toBe(TimeDoctorImportEntity::Task)
        ->and(new TimeDoctorImportReport('other-batch')->currentEntity())->toBeNull();
});

test('a retried job that skips or fails the same record again does not count it twice', function (): void {
    $report = new TimeDoctorImportReport('batch-retry');

    foreach (range(1, 2) as $attempt) {
        $report->skip(TimeDoctorImportEntity::User, 'u1', 'Time Doctor user has no email.', ['name' => 'Ana']);
        $report->fail(TimeDoctorImportEntity::Project, 'p1', 'Name already used by another project.');
    }

    $report->skip(TimeDoctorImportEntity::User, 'u2', 'Time Doctor user has no email.', ['name' => 'Bia']);

    $snapshot = $report->snapshot();

    expect($snapshot['counts']['user']['skipped'])->toBe(2)
        ->and($snapshot['skipped']['items'])->toHaveCount(2)
        ->and($snapshot['counts']['project']['failed'])->toBe(1)
        ->and($snapshot['failed']['items'])->toHaveCount(1);
});
