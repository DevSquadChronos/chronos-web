<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportItemOutcome;
use App\Enums\TimeDoctorImportStatus;
use App\Enums\TimeDoctorImportWindowStatus;
use App\Models\Organization;
use App\Models\TimeDoctorConnection;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportItem;
use App\Models\TimeDoctorImportWindow;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

test('a new import is pending with zero progress and full history', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization) {
        $import = TimeDoctorImport::factory()->create()->fresh();

        expect($import->organization_id)->toBe($organization->id)
            ->and($import->status)->toBe(TimeDoctorImportStatus::Pending)
            ->and($import->start_date)->toBeNull()
            ->and($import->current_phase)->toBeNull()
            ->and($import->total_steps)->toBe(0)
            ->and($import->completed_steps)->toBe(0)
            ->and($import->isFinished())->toBeFalse()
            ->and($import->connection)->not->toBeNull()
            ->and($import->startedBy)->not->toBeNull()
            ->and($organization->timeDoctorImports->modelKeys())->toBe([$import->id]);
    });
});

test('the summary round-trips as an array and start date as a date', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $summary = [
            'project'    => ['created' => 3, 'updated' => 1, 'skipped' => 0, 'failed' => 0],
            'time_entry' => ['created' => 100, 'updated' => 0, 'skipped' => 12, 'failed' => 2],
        ];

        $import = TimeDoctorImport::factory()->since(now()->subYears(2))->create(['summary' => $summary])->fresh();

        expect($import->summary)->toEqual($summary)
            ->and($import->start_date->toDateString())->toBe(now()->subYears(2)->toDateString());
    });
});

test('only terminal statuses are finished', function (TimeDoctorImportStatus $status, bool $finished) {
    expect($status->isFinished())->toBe($finished);
})->with([
    [TimeDoctorImportStatus::Pending, false],
    [TimeDoctorImportStatus::Running, false],
    [TimeDoctorImportStatus::Completed, true],
    [TimeDoctorImportStatus::CompletedWithFailures, true],
    [TimeDoctorImportStatus::Failed, true],
]);

test('factory states set status and timing', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $connection = TimeDoctorConnection::factory()->create();
        $import     = fn() => TimeDoctorImport::factory()->for($connection, 'connection');

        expect($import()->running()->create()->status)->toBe(TimeDoctorImportStatus::Running)
            ->and($import()->completed()->create()->isFinished())->toBeTrue()
            ->and($import()->completedWithFailures()->create()->finished_at)->not->toBeNull()
            ->and($import()->failed('boom')->create()->last_error)->toBe('boom');
    });
});

test('items are listed through the import', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization) {
        $import  = TimeDoctorImport::factory()->create();
        $skipped = TimeDoctorImportItem::factory()->for($import, 'import')->create([
            'context' => ['start' => '2026-01-05T09:00:00Z'],
        ]);
        $failed = TimeDoctorImportItem::factory()->for($import, 'import')->failed()->create([
            'entity' => TimeDoctorImportEntity::Project,
        ]);

        expect($skipped->organization_id)->toBe($organization->id)
            ->and($import->items)->toHaveCount(2)
            ->and($skipped->fresh()->context)->toBe(['start' => '2026-01-05T09:00:00Z'])
            ->and($skipped->fresh()->outcome)->toBe(TimeDoctorImportItemOutcome::Skipped)
            ->and($failed->fresh()->entity)->toBe(TimeDoctorImportEntity::Project)
            ->and($failed->import->is($import))->toBeTrue();
    });
});

test('windows start pending and can be marked failed', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () use ($organization) {
        $import = TimeDoctorImport::factory()->create();
        $window = TimeDoctorImportWindow::factory()->for($import, 'import')->create()->fresh();

        expect($window->organization_id)->toBe($organization->id)
            ->and($window->status)->toBe(TimeDoctorImportWindowStatus::Pending)
            ->and($window->attempts)->toBe(0)
            ->and($window->ends_on->diffInDays($window->starts_on))->toEqual(-6.0)
            ->and($import->windows->modelKeys())->toBe([$window->id]);

        $window->update([
            'status'     => TimeDoctorImportWindowStatus::Failed,
            'attempts'   => $window->attempts + 1,
            'last_error' => 'timeout',
        ]);

        expect($window->fresh()->status)->toBe(TimeDoctorImportWindowStatus::Failed)
            ->and($window->fresh()->attempts)->toBe(1)
            ->and($window->fresh()->last_error)->toBe('timeout')
            ->and(TimeDoctorImportWindow::factory()->for($import, 'import')->done()->create()->status)
            ->toBe(TimeDoctorImportWindowStatus::Done);
    });
});

test('a duplicate window for the same import user and start is rejected', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $import = TimeDoctorImport::factory()->create();
        $window = TimeDoctorImportWindow::factory()->for($import, 'import')->create();

        expect(fn() => TimeDoctorImportWindow::factory()->for($import, 'import')->create([
            'time_doctor_user_id' => $window->time_doctor_user_id,
            'starts_on'           => $window->starts_on,
        ]))->toThrow(UniqueConstraintViolationException::class);
    });
});

test('deleting an organization cascades to the import tables', function () {
    $organization = Organization::factory()->create();

    $organization->run(function () {
        $import = TimeDoctorImport::factory()->create();
        TimeDoctorImportItem::factory()->for($import, 'import')->create();
        TimeDoctorImportWindow::factory()->for($import, 'import')->create();
    });

    $organization->delete();

    expect(DB::table('time_doctor_connections')->count())->toBe(0)
        ->and(DB::table('time_doctor_imports')->count())->toBe(0)
        ->and(DB::table('time_doctor_import_items')->count())->toBe(0)
        ->and(DB::table('time_doctor_import_windows')->count())->toBe(0);
});
