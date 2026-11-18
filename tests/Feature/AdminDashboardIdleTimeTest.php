<?php

declare(strict_types = 1);

use App\Enums\OrganizationPermission;
use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @param array<string, mixed> $query
 *
 * @return array{hours: float|int, percentage: int}
 */
function idleTimePayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{hours: float|int, percentage: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'idleTime',
    ])->viewData('page')['props']['idleTime'];

    return $payload;
}

/**
 * Tracks an hour today on the project and records the given idle and active one-minute samples.
 */
function idleWork(User $member, Project $project, int $idleSamples, int $activeSamples = 0, ?Carbon $day = null, int $silentMeetingSamples = 0): void
{
    $day ??= Carbon::today();
    $task = Task::factory()->create(['project_id' => $project->id]);

    TimeEntry::factory()->forUser($member->id)->forProject($project)->lasting(3600)->onDay($day)->create(['task_id' => $task->id]);

    $session = TrackingSession::factory()->startedBy($member)->create(['task_id' => $task->id]);
    $start   = $day->copy()->setTime(9, 0);

    foreach ([[$idleSamples, 'idle'], [$activeSamples, 'active'], [$silentMeetingSamples, 'silentMeeting']] as $offset => [$count, $state]) {
        if ($count === 0) {
            continue;
        }

        $samples = $state === 'silentMeeting' ? Activity::factory()->idle()->inMeeting() : Activity::factory()->{$state}();

        $samples->forSession($session)->count($count)
            ->sequence(fn(Sequence $sequence) => ['captured_at' => $start->copy()->addHours($offset)->addMinutes($sequence->index)])
            ->create();
    }
}

test('the card sums idle minutes and reads them against tracked time', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 15, activeSamples: 20);
    });

    expect(idleTimePayload($user))->toBe(['hours' => 0.3, 'percentage' => 25]);
});

test('silent minutes spent in a meeting are not idle', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 15, silentMeetingSamples: 30);
    });

    expect(idleTimePayload($user))->toBe(['hours' => 0.3, 'percentage' => 25]);
});

test('a sample with any keyboard or mouse activity is not idle', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 0, activeSamples: 30);
    });

    expect(idleTimePayload($user))->toBe(['hours' => 0.0, 'percentage' => 0]);
});

test('idle samples outside the range are not counted', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $project = Project::factory()->create();

        idleWork($user, $project, idleSamples: 6);
        idleWork($user, $project, idleSamples: 30, day: Carbon::today()->subDays(20));
    });

    expect(idleTimePayload($user)['percentage'])->toBe(10)
        ->and(idleTimePayload($user, ['range' => 30])['percentage'])->toBe(30);
});

test('idle never exceeds what the person tracked', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 90);
    });

    expect(idleTimePayload($user))->toBe(['hours' => 1.0, 'percentage' => 100]);
});

test('the project filter narrows idle to sessions on that project', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();

        idleWork($user, $counted, idleSamples: 30);
        idleWork($user, Project::factory()->create(), idleSamples: 0);

        return $counted->id;
    });

    expect(idleTimePayload($user)['percentage'])->toBe(25)
        ->and(idleTimePayload($user, ['project' => $projectId])['percentage'])->toBe(50);
});

test('the person filter narrows idle to that person', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        $project = Project::factory()->create();

        idleWork($user, $project, idleSamples: 0);
        idleWork($colleague, $project, idleSamples: 12);
    });

    expect(idleTimePayload($user, ['person' => $colleague->id]))->toBe(['hours' => 0.2, 'percentage' => 20]);
});

test('the role filter narrows idle to members holding that role', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        $project = Project::factory()->create();

        idleWork($user, $project, idleSamples: 6);
        idleWork($developer, $project, idleSamples: 30);
    });

    expect(idleTimePayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]])['percentage'])->toBe(50)
        ->and(idleTimePayload($user, ['role' => [DefaultOrganizationRoles::OWNER]])['percentage'])->toBe(10);
});

test('a developer sees only their own idle time', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        idleWork($developer, $project, idleSamples: 6);
        idleWork($teammate, $project, idleSamples: 60);
    });

    expect(idleTimePayload($developer)['percentage'])->toBe(10);
});

test('another organization idle samples never reach the card', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 60);
    });

    $user->currentOrganization->run(function () use ($user): void {
        idleWork($user, Project::factory()->create(), idleSamples: 6);
    });

    expect(idleTimePayload($user)['percentage'])->toBe(10);
});
