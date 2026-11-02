<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

test('an entry synced by the tracker is tracked', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $taskId       = taskReachableBy($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/{$organization->slug}/tracking/sessions", [
            'client_session_id' => Str::uuid()->toString(),
            'task_id'           => $taskId,
            'started_at'        => '2026-09-04T13:00:00Z',
            'status'            => 'paused',
            'periods'           => [['started_at' => '2026-09-04T13:00:00Z', 'ended_at' => '2026-09-04T13:25:00Z']],
        ])
        ->assertAccepted();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->source)->toBe(TimeEntrySource::Tracked));
});

test('an entry added on the edit time page is manual', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->sole()->source)->toBe(TimeEntrySource::Manual));
});

test('editing a tracked entry makes it manual', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $entry        = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T11:00:00Z');

    expect($entry->source)->toBe(TimeEntrySource::Tracked);

    actingAs($member)
        ->put(timeEntryUpdateUrl($organization, $entry), timeEntryUpdatePayload($project, $entry))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect($entry->fresh()->source)->toBe(TimeEntrySource::Manual));
});

test('the tail split off by an overwrite keeps the source of the original entry', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $organization->run(function () use ($member) {
        TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => '2026-09-15 06:00:00',
            'ended_at'   => '2026-09-15 14:00:00',
        ]);

        app(OverwriteOverlappingEntries::class)->handle(
            $member,
            $member,
            CarbonImmutable::parse('2026-09-15T09:00:00Z'),
            CarbonImmutable::parse('2026-09-15T10:00:00Z'),
            'Client call',
        );

        expect(TimeEntry::query()->orderBy('started_at')->pluck('source')->all())
            ->toBe([TimeEntrySource::Pto, TimeEntrySource::Pto]);
    });
});

test('trimming a pto entry keeps it a pto', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $organization->run(function () use ($member) {
        $pto = TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => '2026-09-15 06:00:00',
            'ended_at'   => '2026-09-15 14:00:00',
        ]);

        app(OverwriteOverlappingEntries::class)->handle(
            $member,
            $member,
            CarbonImmutable::parse('2026-09-15T13:00:00Z'),
            CarbonImmutable::parse('2026-09-15T15:00:00Z'),
            'Client call',
        );

        $fresh = $pto->fresh();

        expect($fresh->source)->toBe(TimeEntrySource::Pto)
            ->and($fresh->project_id)->toBeNull()
            ->and($fresh->ended_at->toIso8601ZuluString())->toBe('2026-09-15T13:00:00Z');
    });
});

test('the backfill marks manually adjusted entries as manual', function () {
    $organization = Organization::factory()->create();

    [$adjusted, $tracked] = $organization->run(fn() => [
        TimeEntry::factory()->manuallyAdjusted()->create(['source' => TimeEntrySource::Tracked]),
        TimeEntry::factory()->create(),
    ]);

    $migration = require collect(glob(database_path('migrations/*_backfill_time_entries_source.php')))->sole();
    $migration->up();

    $organization->run(function () use ($adjusted, $tracked) {
        expect($adjusted->fresh()->source)->toBe(TimeEntrySource::Manual)
            ->and($tracked->fresh()->source)->toBe(TimeEntrySource::Tracked);
    });
});
