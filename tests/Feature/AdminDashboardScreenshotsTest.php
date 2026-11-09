<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/**
 * @param array<string, mixed> $query
 *
 * @return array{count: int}
 */
function screenshotsPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    actingAs($user);

    $page = get($url)->viewData('page');

    /** @var array{count: int} $payload */
    $payload = get($url, [
        'X-Inertia-Version'           => $page['version'],
        'X-Inertia-Partial-Component' => 'dashboard/admin',
        'X-Inertia-Partial-Data'      => 'screenshots',
    ])->viewData('page')['props']['screenshots'];

    return $payload;
}

test('the card counts every capture taken inside the range', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $morning = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $evening = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDay())->create();

        Screenshot::factory()->count(2)->forEntry($morning)->create();
        Screenshot::factory()->forEntry($evening)->create();
    });

    expect(screenshotsPayload($user))->toBe(['count' => 3]);
});

test('captures on work outside the range are not counted', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $recent = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $stale  = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();

        Screenshot::factory()->forEntry($recent)->create();
        Screenshot::factory()->count(4)->forEntry($stale)->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(1);
});

test('a capture belongs to the range through the work it documents', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $stale = TimeEntry::factory()->forUser($user->id)->lasting(3600)
            ->onDay(Carbon::today()->subDays(20))->create();

        Screenshot::factory()->count(3)->forEntry($stale)->create(['captured_at' => Carbon::today()->setTime(9, 0)]);
    });

    expect(screenshotsPayload($user)['count'])->toBe(0);
})->note(
    'Deliberately impossible data: a capture stamped today on a session from twenty days ago. '
    . 'The count follows the entry, not captured_at, because that is the only path by which a '
    . 'screenshot inherits its project, its owner and the caller visibility. The two readings '
    . 'agree for every capture the tracker can actually produce, since DTT-37 bounds an entry '
    . 'to one calendar day. This test states the rule rather than leaving it to a fixture default.'
);

test('widening the range can only raise the count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $recent = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $older  = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();

        Screenshot::factory()->forEntry($recent)->create();
        Screenshot::factory()->count(2)->forEntry($older)->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(1)
        ->and(screenshotsPayload($user, ['range' => 30])['count'])->toBe(3);
});

test('an organization that never captured anything reads zero', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(screenshotsPayload($user))->toBe(['count' => 0]);
});

test('a capture still counts when the time it documented was discarded', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())
            ->withDiscardedIdle(3600)->create();

        Screenshot::factory()->count(2)->forEntry($entry)->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(2);
});

test('the project filter narrows the count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        Screenshot::factory()->count(2)->forEntry(
            TimeEntry::factory()->forUser($user->id)->forProject($counted)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
        Screenshot::factory()->count(3)->forEntry(
            TimeEntry::factory()->forUser($user->id)->forProject($ignored)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();

        return $counted->id;
    });

    expect(screenshotsPayload($user)['count'])->toBe(5)
        ->and(screenshotsPayload($user, ['project' => $projectId])['count'])->toBe(2);
});

test('the person filter narrows the count', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $colleague): void {
        Screenshot::factory()->forEntry(
            TimeEntry::factory()->forUser($user->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
        Screenshot::factory()->count(3)->forEntry(
            TimeEntry::factory()->forUser($colleague->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($user, ['person' => $colleague->id])['count'])->toBe(3);
});

test('the role filter narrows the count to members holding that role', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        Screenshot::factory()->count(2)->forEntry(
            TimeEntry::factory()->forUser($user->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
        Screenshot::factory()->count(5)->forEntry(
            TimeEntry::factory()->forUser($developer->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]])['count'])->toBe(5)
        ->and(screenshotsPayload($user, ['role' => [DefaultOrganizationRoles::OWNER]])['count'])->toBe(2);
});

test('filters that match nothing read zero rather than the unfiltered count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        Screenshot::factory()->count(4)->forEntry(
            TimeEntry::factory()->forUser($user->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($user, ['role' => [DefaultOrganizationRoles::ADMIN]])['count'])->toBe(0);
});

test('a developer counts only the captures taken of their own work', function (): void {
    $developer = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate  = User::factory()->create();
    $developer->currentOrganization->users()->attach($teammate, ['role_id' => $developer->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $developer->currentOrganization->run(function () use ($developer, $teammate): void {
        $project = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $developer->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $project->organization_id, 'project_id' => $project->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Screenshot::factory()->count(2)->forEntry(
            TimeEntry::factory()->forUser($developer->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
        Screenshot::factory()->count(7)->forEntry(
            TimeEntry::factory()->forUser($teammate->id)->forProject($project)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($developer)['count'])->toBe(2);
});

test('a product manager counts the captures taken on their own projects', function (): void {
    $manager  = User::factory()->withOrganization(role: DefaultOrganizationRoles::MANAGER)->withOrganizationPermission(OrganizationPermission::ViewAdminDashboard)->create();
    $teammate = User::factory()->create();
    $stranger = User::factory()->create();
    $manager->currentOrganization->users()->attach($teammate, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);
    $manager->currentOrganization->users()->attach($stranger, ['role_id' => $manager->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $manager->currentOrganization->run(function () use ($manager, $teammate, $stranger): void {
        $own       = Project::factory()->create();
        $unrelated = Project::factory()->create();

        DB::table('project_user')->insert([
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $manager->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $own->organization_id, 'project_id' => $own->id, 'user_id' => $teammate->id, 'created_at' => now(), 'updated_at' => now()],
            ['organization_id' => $unrelated->organization_id, 'project_id' => $unrelated->id, 'user_id' => $stranger->id, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Screenshot::factory()->count(3)->forEntry(
            TimeEntry::factory()->forUser($teammate->id)->forProject($own)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
        Screenshot::factory()->count(9)->forEntry(
            TimeEntry::factory()->forUser($stranger->id)->forProject($unrelated)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($manager)['count'])->toBe(3);
});

test('a deleted capture leaves the count', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        Screenshot::factory()->count(4)->forEntry($entry)->create();
        Screenshot::factory()->deleted()->forEntry($entry)->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(4);
});

test('an entry whose every capture was deleted contributes nothing', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $kept    = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        $emptied = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        Screenshot::factory()->forEntry($kept)->create();
        Screenshot::factory()->count(3)->deleted()->forEntry($emptied)->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(1);
});

test('deleting one capture lowers the count by exactly one', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        Screenshot::factory()->count(3)->lasting(600)->forEntry(
            TimeEntry::factory()->forUser($user->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    $before = screenshotsPayload($user)['count'];

    $user->currentOrganization->run(function () use ($user): void {
        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::query()->firstOrFail()->id]);
    });

    expect($before - screenshotsPayload($user)['count'])->toBe(1);
});

test('another organization captures never reach the count', function (): void {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function (): void {
        Screenshot::factory()->count(12)->forEntry(
            TimeEntry::factory()->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    $user->currentOrganization->run(function () use ($user): void {
        Screenshot::factory()->count(2)->forEntry(
            TimeEntry::factory()->forUser($user->id)
                ->lasting(3600)->onDay(Carbon::today())->create()
        )->create();
    });

    expect(screenshotsPayload($user)['count'])->toBe(2);
});
