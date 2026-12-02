<?php

declare(strict_types = 1);

use App\Enums\TimeEntrySource;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;

/** @param array<int, array{started_at: string, ended_at: string}> $periods */
function syncTrackedSession(Organization $organization, User $member, int $taskId, string $clientSessionId, array $periods): void
{
    test()->withHeaders(tokenHeaderFor($member))
        ->postJson("/api/organizations/{$organization->slug}/tracking/sessions", [
            'client_session_id' => $clientSessionId,
            'task_id'           => $taskId,
            'started_at'        => $periods[0]['started_at'],
            'status'            => 'paused',
            'periods'           => $periods,
        ])
        ->assertAccepted();
}

function ptoOnSeptember15(Organization $organization, User $member): TimeEntry
{
    return $organization->run(fn(): TimeEntry => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-09-15 09:00:00',
        'ended_at'   => '2026-09-15 17:00:00',
    ]));
}

test('time tracked inside a pto day is kept next to the pto', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $taskId       = taskReachableBy($organization, $member);
    $pto          = ptoOnSeptember15($organization, $member);

    syncTrackedSession($organization, $member, $taskId, Str::uuid()->toString(), [
        ['started_at' => '2026-09-15T10:00:00Z', 'ended_at' => '2026-09-15T11:00:00Z'],
    ]);

    $organization->run(function () use ($pto): void {
        $entries = TimeEntry::query()->orderBy('started_at')->get();

        expect($entries)->toHaveCount(2)
            ->and($entries->pluck('source')->all())->toBe([TimeEntrySource::Pto, TimeEntrySource::Tracked])
            ->and($pto->fresh()->started_at->toIso8601ZuluString())->toBe('2026-09-15T09:00:00Z')
            ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T17:00:00Z');
    });
});

test('syncing a session again with more periods leaves the pto untouched', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $taskId       = taskReachableBy($organization, $member);
    $pto          = ptoOnSeptember15($organization, $member);
    $session      = Str::uuid()->toString();

    syncTrackedSession($organization, $member, $taskId, $session, [
        ['started_at' => '2026-09-15T10:00:00Z', 'ended_at' => '2026-09-15T11:00:00Z'],
    ]);

    syncTrackedSession($organization, $member, $taskId, $session, [
        ['started_at' => '2026-09-15T10:00:00Z', 'ended_at' => '2026-09-15T11:30:00Z'],
        ['started_at' => '2026-09-15T12:00:00Z', 'ended_at' => '2026-09-15T12:30:00Z'],
    ]);

    $organization->run(function () use ($pto): void {
        expect(TimeEntry::query()->where('source', TimeEntrySource::Tracked)->count())->toBe(2)
            ->and(TimeEntry::query()->where('source', TimeEntrySource::Pto)->count())->toBe(1)
            ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T17:00:00Z');
    });
});

test('a manual entry outside the pto range on the same day is created and the pto stays', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $pto          = ptoOnSeptember15($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project, [
            'started_at' => '2026-09-15T17:00:00.000Z',
            'ended_at'   => '2026-09-15T18:00:00.000Z',
            'overwrite'  => true,
        ]))
        ->assertSessionHasNoErrors();

    $organization->run(fn() => expect(TimeEntry::query()->count())->toBe(2)
        ->and($pto->fresh()->ended_at->toIso8601ZuluString())->toBe('2026-09-15T17:00:00Z'));
});
