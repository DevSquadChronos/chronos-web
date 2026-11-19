<?php

declare(strict_types = 1);

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\DashboardPeriod;
use App\Enums\MeetingApp;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

function meetingMember(): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create();
}

function meetingMinute(string $time): CarbonImmutable
{
    return CarbonImmutable::parse("2026-10-07 {$time}", 'UTC');
}

/**
 * @param ?array<int, int> $projectIds
 *
 * @return array{trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int}
 */
function measureMeeting(Organization $organization, User $member, ?array $projectIds = null): array
{
    $window = DashboardWindowDTO::forDates(DashboardPeriod::Range, '2026-10-07', '2026-10-07', 'UTC');

    return $organization->run(fn() => app(MeasureTrackedTime::class)->perPerson([$member->id], $window, $projectIds))[$member->id];
}

/** Stores one sample per minute, `$count` of them, starting at `$firstMinute`. */
function meetingSamples(Organization $organization, TrackingSession $session, string $firstMinute, int $count, ?MeetingApp $meetingApp): void
{
    $organization->run(function () use ($session, $firstMinute, $count, $meetingApp): void {
        $start = meetingMinute($firstMinute);

        for ($minute = 0; $minute < $count; $minute++) {
            $factory = Activity::factory()->forSession($session)->idle()->at($start->addMinutes($minute));

            ($meetingApp === null ? $factory : $factory->inMeeting($meetingApp))->create();
        }
    });
}

function meetingSession(Organization $organization, User $member, ?Project $project = null): TrackingSession
{
    return $organization->run(fn(): TrackingSession => TrackingSession::factory()->startedBy($member)->create(
        $project instanceof Project ? ['task_id' => Task::factory()->create(['project_id' => $project->id])->id] : [],
    ));
}

test('a thirty minute call is measured as thirty minutes of meeting time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600);
    meetingSamples($organization, meetingSession($organization, $member), '08:01', 30, MeetingApp::Zoom);

    expect(measureMeeting($organization, $member)['meetingSeconds'])->toBe(1800);
});

test('only the minutes of a huddle count while the app stays open the rest of the hour', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;
    $session      = meetingSession($organization, $member);

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600);
    meetingSamples($organization, $session, '08:01', 20, null);
    meetingSamples($organization, $session, '08:21', 15, MeetingApp::SlackHuddle);
    meetingSamples($organization, $session, '08:36', 24, null);

    expect(measureMeeting($organization, $member)['meetingSeconds'])->toBe(900);
});

test('minutes without a meeting app add no meeting time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600);
    meetingSamples($organization, meetingSession($organization, $member), '08:01', 10, null);

    expect(measureMeeting($organization, $member)['meetingSeconds'])->toBe(0);
});

test('meeting minutes outside the tracked time entries are not counted', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;
    $session      = meetingSession($organization, $member);

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 600);
    $deleted = userDashboardEntry($organization, $member, meetingMinute('09:00'), 600);
    $organization->run(fn() => $deleted->delete());

    meetingSamples($organization, $session, '08:05', 1, MeetingApp::Zoom);
    meetingSamples($organization, $session, '08:30', 1, MeetingApp::Zoom);
    meetingSamples($organization, $session, '09:05', 1, MeetingApp::Zoom);

    expect(measureMeeting($organization, $member)['meetingSeconds'])->toBe(60);
});

test('meeting time never exceeds tracked time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 90);

    $organization->run(function () use ($member): void {
        $session = TrackingSession::factory()->startedBy($member)->create();

        Activity::factory()->forSession($session)->inMeeting()->at(meetingMinute('08:00')->addSeconds(30))->create();
        Activity::factory()->forSession($session)->inMeeting()->at(meetingMinute('08:01'))->create();
    });

    $measured = measureMeeting($organization, $member);

    expect($measured['trackedSeconds'])->toBe(90)
        ->and($measured['meetingSeconds'])->toBe(90);
});

test('a person with no tracked time has no meeting time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;

    meetingSamples($organization, meetingSession($organization, $member), '08:01', 5, MeetingApp::Zoom);

    expect(measureMeeting($organization, $member))->toMatchArray(['trackedSeconds' => 0, 'meetingSeconds' => 0]);
});

test('the project filter keeps only the meeting minutes of sessions on those projects', function (): void {
    $member            = meetingMember();
    $organization      = $member->currentOrganization;
    [$apollo, $hidden] = $organization->run(fn() => [Project::factory()->create(), Project::factory()->create()]);

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600, ['project_id' => $apollo->id]);
    userDashboardEntry($organization, $member, meetingMinute('10:00'), 3600, ['project_id' => $hidden->id]);

    meetingSamples($organization, meetingSession($organization, $member, $apollo), '08:05', 5, MeetingApp::Zoom);
    meetingSamples($organization, meetingSession($organization, $member, $hidden), '10:05', 3, MeetingApp::Zoom);

    expect(measureMeeting($organization, $member, [$apollo->id])['meetingSeconds'])->toBe(300)
        ->and(measureMeeting($organization, $member)['meetingSeconds'])->toBe(480);
});

test('silent minutes in a meeting are meeting time and not idle time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600);
    meetingSamples($organization, meetingSession($organization, $member), '08:01', 30, MeetingApp::MicrosoftTeams);

    expect(measureMeeting($organization, $member))->toMatchArray(['meetingSeconds' => 1800, 'idleSeconds' => 0]);
});

test('silent minutes outside a meeting still count as idle time', function (): void {
    $member       = meetingMember();
    $organization = $member->currentOrganization;
    $session      = meetingSession($organization, $member);

    userDashboardEntry($organization, $member, meetingMinute('08:00'), 3600);
    meetingSamples($organization, $session, '08:01', 10, null);
    meetingSamples($organization, $session, '08:11', 20, MeetingApp::Zoom);

    expect(measureMeeting($organization, $member))->toMatchArray(['meetingSeconds' => 1200, 'idleSeconds' => 600]);
});
