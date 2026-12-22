<?php

declare(strict_types = 1);

use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Project;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function teamSummaryLocal(string $localDateTime): CarbonImmutable
{
    return CarbonImmutable::parse($localDateTime, 'America/Sao_Paulo')->utc();
}

function teamSummaryLead(): User
{
    return teamLead(['timezone' => 'America/Sao_Paulo']);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('tracked and manual time sum the selected people over the window', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;
    $first        = activeMemberOf($organization);
    $second       = activeMemberOf($organization);

    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $first, teamSummaryLocal('2026-10-07 09:00'), 1800);
    userDashboardEntry($organization, $second, teamSummaryLocal('2026-10-07 10:00'), 900, ['manually_adjusted_at' => now()]);

    leadEveryProject($lead);

    $summary = teamDashboardSlot($lead, 'summary');

    expect($summary['trackedSeconds'])->toBe(6300)
        ->and($summary['manualSeconds'])->toBe(900)
        ->and($summary['peopleCount'])->toBe(3)
        ->and(teamDashboardSlot($lead, 'summary', ['people' => [$first->id, $second->id]]))->toMatchArray(['trackedSeconds' => 2700, 'manualSeconds' => 900, 'peopleCount' => 2]);
});

test('soft-deleted entries and entries outside the window are excluded', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;

    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 00:00'), 600);
    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-06 23:59'), 1200);
    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-08 00:00'), 2400);
    $deleted = userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 10:00'), 4800);

    $organization->run(fn() => $deleted->delete());

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary')['trackedSeconds'])->toBe(600);
});

test('idle time is capped per person at that person tracked time', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;
    $member       = activeMemberOf($organization);

    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 08:00'), 3600);
    userDashboardEntry($organization, $member, teamSummaryLocal('2026-10-07 08:00'), 90);

    $organization->run(function () use ($lead, $member): void {
        $ownerSession  = TrackingSession::factory()->startedBy($lead)->create();
        $memberSession = TrackingSession::factory()->startedBy($member)->create();

        insertActivities($ownerSession, activityMinutes(teamSummaryLocal('2026-10-07 08:00'), 10, firstMinute: 1));

        Activity::factory()->forSession($memberSession)->idle()->at(teamSummaryLocal('2026-10-07 08:00')->addSeconds(30))->create();
        Activity::factory()->forSession($memberSession)->idle()->at(teamSummaryLocal('2026-10-07 08:01'))->create();

        Activity::factory()->forSession($ownerSession)->active()->at(teamSummaryLocal('2026-10-07 09:00'))->create();
        Activity::factory()->forSession($ownerSession)->idle()->at(teamSummaryLocal('2026-10-06 23:59'))->create();
    });

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary')['idleSeconds'])->toBe(600 + 90);
});

test('working now counts running sessions synced or active in the last five minutes', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;
    $synced       = activeMemberOf($organization);
    $active       = activeMemberOf($organization);
    $stale        = activeMemberOf($organization);
    $paused       = activeMemberOf($organization);

    $organization->run(function () use ($synced, $active, $stale, $paused): void {
        TrackingSession::factory()->startedBy($synced)->syncedAt(now()->subMinutes(2))->create();

        $activeSession = TrackingSession::factory()->startedBy($active)->syncedAt(now()->subMinutes(10))->create();
        Activity::factory()->forSession($activeSession)->active()->at(now()->subMinutes(2))->create();

        $staleSession = TrackingSession::factory()->startedBy($stale)->syncedAt(now()->subMinutes(6))->create();
        Activity::factory()->forSession($staleSession)->active()->at(now()->subMinutes(6))->create();

        TrackingSession::factory()->startedBy($paused)->paused()->syncedAt(now())->create();
    });

    leadEveryProject($lead);

    $summary = teamDashboardSlot($lead, 'summary');

    expect($summary['workingNowCount'])->toBe(2)
        ->and($summary['peopleCount'])->toBe(5);
});

test('a manager only counts time on their own projects but sees anyone working now', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;
    $manager      = activeMemberOf($organization, DefaultOrganizationRoles::MANAGER);
    $member       = activeMemberOf($organization);
    $manager->update(['timezone' => 'America/Sao_Paulo', 'current_organization_id' => $organization->id]);

    [$own, $other] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    attachToProject($organization, $own, $manager);
    attachToProject($organization, $own, $member);

    userDashboardEntry($organization, $member, teamSummaryLocal('2026-10-07 08:00'), 3600, ['project_id' => $own->id]);
    userDashboardEntry($organization, $member, teamSummaryLocal('2026-10-07 10:00'), 1800, ['project_id' => $other->id, 'manually_adjusted_at' => now()]);

    $organization->run(function () use ($member, $own, $other): void {
        $ownSession   = TrackingSession::factory()->startedBy($member)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $own->id])->id]);
        $otherSession = TrackingSession::factory()->startedBy($member)->syncedAt(now())->create(['task_id' => Task::factory()->create(['project_id' => $other->id])->id]);

        Activity::factory()->forSession($ownSession)->idle()->at(teamSummaryLocal('2026-10-07 08:01'))->create();
        Activity::factory()->forSession($otherSession)->idle()->at(teamSummaryLocal('2026-10-07 10:01'))->create();
    });

    expect(teamDashboardSlot($manager, 'summary'))->toBe([
        'trackedSeconds'  => 3600,
        'manualSeconds'   => 0,
        'idleSeconds'     => 60,
        'meetingSeconds'  => 0,
        'peopleCount'     => 2,
        'workingNowCount' => 1,
    ]);
});

test('the project filter narrows tracked, manual and idle time to that project', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;

    [$alpha, $beta] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    attachToProject($organization, $alpha, $lead);

    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 08:00'), 3600, ['project_id' => $alpha->id, 'manually_adjusted_at' => now()]);
    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 10:00'), 1800, ['project_id' => $beta->id]);

    $organization->run(function () use ($lead, $alpha, $beta): void {
        $alphaSession = TrackingSession::factory()->startedBy($lead)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $alpha->id])->id]);
        $betaSession  = TrackingSession::factory()->startedBy($lead)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $beta->id])->id]);

        Activity::factory()->forSession($alphaSession)->idle()->at(teamSummaryLocal('2026-10-07 08:01'))->create();
        Activity::factory()->forSession($betaSession)->idle()->at(teamSummaryLocal('2026-10-07 10:01'))->create();
        Activity::factory()->forSession($betaSession)->idle()->at(teamSummaryLocal('2026-10-07 10:02'))->create();
    });

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary', ['project' => [$alpha->id]]))->toMatchArray([
        'trackedSeconds' => 3600,
        'manualSeconds'  => 3600,
        'idleSeconds'    => 60,
    ]);
});

test('a window with no data returns zeros', function (): void {
    $lead = teamSummaryLead();
    activeMemberOf($lead->currentOrganization);

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary'))->toBe([
        'trackedSeconds'  => 0,
        'manualSeconds'   => 0,
        'idleSeconds'     => 0,
        'meetingSeconds'  => 0,
        'peopleCount'     => 2,
        'workingNowCount' => 0,
    ]);
});

test('meeting time sums the selected people and follows the people and project filters', function (): void {
    $lead         = teamSummaryLead();
    $organization = $lead->currentOrganization;
    $member       = activeMemberOf($organization);

    [$alpha, $beta] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    attachToProject($organization, $alpha, $lead);
    attachToProject($organization, $alpha, $member);

    userDashboardEntry($organization, $lead, teamSummaryLocal('2026-10-07 08:00'), 3600, ['project_id' => $alpha->id]);
    userDashboardEntry($organization, $member, teamSummaryLocal('2026-10-07 08:00'), 3600, ['project_id' => $alpha->id]);
    userDashboardEntry($organization, $member, teamSummaryLocal('2026-10-07 10:00'), 3600, ['project_id' => $beta->id]);

    $organization->run(function () use ($lead, $member, $alpha, $beta): void {
        $leadSession  = TrackingSession::factory()->startedBy($lead)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $alpha->id])->id]);
        $alphaSession = TrackingSession::factory()->startedBy($member)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $alpha->id])->id]);
        $betaSession  = TrackingSession::factory()->startedBy($member)->paused()->create(['task_id' => Task::factory()->create(['project_id' => $beta->id])->id]);

        insertActivities($leadSession, activityMinutes(teamSummaryLocal('2026-10-07 08:00'), 10, firstMinute: 1), meetingApp: MeetingApp::Zoom);
        insertActivities($alphaSession, activityMinutes(teamSummaryLocal('2026-10-07 08:00'), 20, firstMinute: 1), meetingApp: MeetingApp::Zoom);
        insertActivities($betaSession, activityMinutes(teamSummaryLocal('2026-10-07 10:00'), 5, firstMinute: 1), meetingApp: MeetingApp::Zoom);
    });

    leadEveryProject($lead);

    expect(teamDashboardSlot($lead, 'summary')['meetingSeconds'])->toBe(2100)
        ->and(teamDashboardSlot($lead, 'summary', ['people' => [$member->id]])['meetingSeconds'])->toBe(1500)
        ->and(teamDashboardSlot($lead, 'summary', ['project' => [$alpha->id]])['meetingSeconds'])->toBe(1800);
});

test('a team nobody is on sums to nothing', function (): void {
    $lead = teamSummaryLead();

    userDashboardEntry($lead->currentOrganization, $lead, teamSummaryLocal('2026-10-07 08:00'), 3600);

    expect(teamDashboardSlot($lead, 'summary', ['role' => DefaultOrganizationRoles::MEMBER]))
        ->toMatchArray(['trackedSeconds' => 0, 'manualSeconds' => 0, 'peopleCount' => 0]);
});
