<?php

declare(strict_types = 1);

use App\Enums\TimeDoctorImportEntity;
use App\Enums\TimeDoctorImportPhase;
use App\Enums\TimeDoctorImportStatus;
use App\Models\TimeDoctorImport;
use App\Models\TimeDoctorImportItem;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    // Full-page GETs render the Blade shell, which must not need built assets.
    $this->withoutVite();
});

function timeDoctorPageRoute(object $organization): string
{
    return route('integrations.time-doctor.show', ['organization' => $organization->slug]);
}

test('without a connection the page has no import data', function () {
    $owner = User::factory()->withOrganization()->create();

    actingAs($owner)
        ->get(timeDoctorPageRoute($owner->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->component('organization-settings/time-doctor-integration')
            ->where('timeDoctor', null)
            ->where('timeDoctorImport', null)
            ->where('timeDoctorImportItems', null));
});

test('a connected organization without imports has no import data', function () {
    [$organization, $owner] = connectedTimeDoctorOrganization();

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctor.credentialsStored', true)
            ->where('timeDoctor.connectedBy', $owner->name)
            ->where('timeDoctorImport', null)
            ->where('timeDoctorImportItems', null));
});

test('a running import exposes progress and live counters', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(fn() => TimeDoctorImport::factory()->running()->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'current_phase'             => TimeDoctorImportPhase::Projects,
        'total_steps'               => 5,
        'completed_steps'           => 1,
        'summary'                   => ['users' => ['created' => 4, 'updated' => 1, 'skipped' => 2, 'failed' => 0]],
    ]));

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctorImport.status', 'running')
            ->where('timeDoctorImport.currentPhase', 'projects')
            ->where('timeDoctorImport.completedSteps', 1)
            ->where('timeDoctorImport.totalSteps', 5)
            ->where('timeDoctorImport.startedBy', $owner->name)
            ->where('timeDoctorImport.summary.0', ['phase' => 'users', 'created' => 4, 'updated' => 1, 'skipped' => 2, 'failed' => 0])
            ->where('timeDoctorImport.summary.1', ['phase' => 'projects', 'created' => 0, 'updated' => 0, 'skipped' => 0, 'failed' => 0]));
});

test('a completed import exposes the per entity summary in phase order with notes', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(fn() => TimeDoctorImport::factory()->completedWithFailures()->since(now()->subYear())->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
        'summary'                   => [
            'memberships' => ['created' => 3, 'updated' => 0, 'skipped' => 0, 'failed' => 0],
            'worklogs'    => ['created' => 100, 'updated' => 5, 'skipped' => 7, 'failed' => 2],
            'notes'       => ['OS only counts Developer-role hours until roles are changed.'],
        ],
    ]));

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctorImport.status', 'completed_with_failures')
            ->where('timeDoctorImport.startDate', now()->subYear()->toDateString())
            ->has('timeDoctorImport.summary', 5)
            ->where('timeDoctorImport.summary.0.phase', 'users')
            ->where('timeDoctorImport.summary.1.phase', 'projects')
            ->where('timeDoctorImport.summary.2.phase', 'tasks')
            ->where('timeDoctorImport.summary.3.phase', 'worklogs')
            ->where('timeDoctorImport.summary.4.phase', 'memberships')
            ->where('timeDoctorImport.summary.3', ['phase' => 'worklogs', 'created' => 100, 'updated' => 5, 'skipped' => 7, 'failed' => 2])
            ->where('timeDoctorImport.summary.4.created', 3)
            ->where('timeDoctorImport.notes', ['OS only counts Developer-role hours until roles are changed.'])
            ->whereType('timeDoctorImport.finishedAt', 'string'));
});

test('a failed import exposes its error', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(fn() => TimeDoctorImport::factory()->failed('Time Doctor rejected the token')->create([
        'time_doctor_connection_id' => $connection->id,
        'started_by_user_id'        => $owner->id,
    ]));

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctorImport.status', 'failed')
            ->where('timeDoctorImport.lastError', 'Time Doctor rejected the token'));
});

test('a failed user is listed with name, email and reason', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(function () use ($owner, $connection): void {
        $import = TimeDoctorImport::factory()->completedWithFailures()->create([
            'time_doctor_connection_id' => $connection->id,
            'started_by_user_id'        => $owner->id,
        ]);

        TimeDoctorImportItem::factory()->failed()->create([
            'time_doctor_import_id' => $import->id,
            'entity'                => TimeDoctorImportEntity::User,
            'external_id'           => 'td-user-1',
            'reason'                => 'Email already taken',
            'context'               => ['name' => 'Ada Lovelace', 'email' => 'ada@example.com'],
        ]);
    });

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctorImportItems.failed.total', 1)
            ->where('timeDoctorImportItems.skipped.total', 0)
            ->where('timeDoctorImportItems.skipped.items', [])
            ->where('timeDoctorImportItems.failed.items.0.entity', 'user')
            ->where('timeDoctorImportItems.failed.items.0.outcome', 'failed')
            ->where('timeDoctorImportItems.failed.items.0.externalId', 'td-user-1')
            ->where('timeDoctorImportItems.failed.items.0.reason', 'Email already taken')
            ->where('timeDoctorImportItems.failed.items.0.name', 'Ada Lovelace')
            ->where('timeDoctorImportItems.failed.items.0.email', 'ada@example.com')
            ->where('timeDoctorImportItems.failed.items.0.startedAt', null));
});

test('time entry and window items expose their context fields', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(function () use ($owner, $connection): void {
        $import = TimeDoctorImport::factory()->completedWithFailures()->create([
            'time_doctor_connection_id' => $connection->id,
            'started_by_user_id'        => $owner->id,
        ]);

        TimeDoctorImportItem::factory()->create([
            'time_doctor_import_id' => $import->id,
            'context'               => ['started_at' => '2026-02-03T09:00:00.000Z', 'project_name' => 'Apollo', 'task_name' => 'Login'],
        ]);
        TimeDoctorImportItem::factory()->failed()->create([
            'time_doctor_import_id' => $import->id,
            'context'               => ['starts_on' => '2026-02-02', 'ends_on' => '2026-02-08'],
        ]);
    });

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeDoctorImportItems.skipped.items.0.startedAt', '2026-02-03T09:00:00.000Z')
            ->where('timeDoctorImportItems.skipped.items.0.projectName', 'Apollo')
            ->where('timeDoctorImportItems.skipped.items.0.taskName', 'Login')
            ->where('timeDoctorImportItems.failed.items.0.startsOn', '2026-02-02')
            ->where('timeDoctorImportItems.failed.items.0.endsOn', '2026-02-08'));
});

test('item lists are capped at 100 with the full total', function () {
    [$organization, $owner, $connection] = connectedTimeDoctorOrganization();

    $organization->run(function () use ($owner, $connection): void {
        $import = TimeDoctorImport::factory()->completedWithFailures()->create([
            'time_doctor_connection_id' => $connection->id,
            'started_by_user_id'        => $owner->id,
        ]);

        TimeDoctorImportItem::factory()->count(150)->create(['time_doctor_import_id' => $import->id]);
    });

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->has('timeDoctorImportItems.skipped.items', 100)
            ->where('timeDoctorImportItems.skipped.total', 150)
            ->has('timeDoctorImportItems.failed.items', 0));
});

test('only the latest import is shown and other organizations imports are not', function () {
    [$organization, $owner, $connection]    = connectedTimeDoctorOrganization();
    [$organizationB, $ownerB, $connectionB] = connectedTimeDoctorOrganization('co2');

    $organization->run(function () use ($owner, $connection): void {
        TimeDoctorImport::factory()->completed()->create(['time_doctor_connection_id' => $connection->id, 'started_by_user_id' => $owner->id]);
        TimeDoctorImport::factory()->running()->create(['time_doctor_connection_id' => $connection->id, 'started_by_user_id' => $owner->id]);
    });
    $organizationB->run(fn() => TimeDoctorImport::factory()->failed('other org')->create(['time_doctor_connection_id' => $connectionB->id, 'started_by_user_id' => $ownerB->id]));

    actingAs($owner)
        ->get(timeDoctorPageRoute($organization))
        ->assertInertia(fn(Assert $page) => $page->where('timeDoctorImport.status', TimeDoctorImportStatus::Running->value));
});

test('admins can view the page and members cannot', function () {
    [$organization] = connectedTimeDoctorOrganization();

    actingAs(activeMemberOf($organization, DefaultOrganizationRoles::ADMIN))
        ->get(timeDoctorPageRoute($organization))
        ->assertOk();

    foreach ([DefaultOrganizationRoles::MANAGER, DefaultOrganizationRoles::MEMBER] as $role) {
        actingAs(activeMemberOf($organization, $role))
            ->get(timeDoctorPageRoute($organization))
            ->assertForbidden();
    }
});
