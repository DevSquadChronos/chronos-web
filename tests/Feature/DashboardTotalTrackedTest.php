<?php

declare(strict_types = 1);

use App\Actions\Tracking\DeleteScreenshot;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 *
 * @return array{hours: float, contributors: int}
 */
function totalTrackedPayload(User $user, array $query = []): array
{
    $url = route('dashboard.index', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array{hours: float, contributors: int} $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard',
            'X-Inertia-Partial-Data'      => 'totalTracked',
        ])
        ->get($url)
        ->viewData('page')['props']['totalTracked'];

    return $payload;
}

test('the total sums the tracked hours inside the range', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(1800)->onDay(Carbon::today()->subDay())->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.5);
});

test('tracked time outside the range is excluded', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(7200)->onDay(Carbon::today()->subDays(10))->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0)
        ->and(totalTrackedPayload($user, ['range' => 14])['hours'])->toBe(3.0);
});

test('the range includes both today and the first day of the window', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(6))->create();
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today()->subDays(7))->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(2.0);
});

test('work spanning midnight lands in the day each part happened', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $yesterday = Carbon::today()->subDay();

        TimeEntry::factory()->forUser($user->id)->create([
            'started_at'       => $yesterday->copy()->setTime(23, 0),
            'ended_at'         => $yesterday->copy()->endOfDay(),
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        TimeEntry::factory()->forUser($user->id)->create([
            'started_at'       => Carbon::today()->startOfDay(),
            'ended_at'         => Carbon::today()->setTime(1, 0),
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(2.0);
});

test('the project filter narrows the total', function () {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($counted)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(7200)->onDay(Carbon::today())->create();

        return $counted->id;
    });

    expect(totalTrackedPayload($user, ['project' => $projectId])['hours'])->toBe(1.0);
});

test('the person filter narrows the total', function () {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role' => DefaultOrganizationRoles::MEMBER]);

    $user->currentOrganization->run(function () use ($user, $colleague) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(7200)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['person' => $colleague->id])['hours'])->toBe(2.0);
});

test('the role filter narrows the total to members holding that role', function () {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role' => DefaultOrganizationRoles::MEMBER]);

    $user->currentOrganization->run(function () use ($user, $developer) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(1800)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['role' => DefaultOrganizationRoles::MEMBER])['hours'])->toBe(0.5)
        ->and(totalTrackedPayload($user, ['role' => DefaultOrganizationRoles::OWNER])['hours'])->toBe(1.0);
});

test('filters combine so that only time matching all of them is counted', function () {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role' => DefaultOrganizationRoles::MEMBER]);

    $projectId = $user->currentOrganization->run(function () use ($user, $colleague) {
        $project = Project::factory()->create();
        $other   = Project::factory()->create();

        DB::table('project_user')->insert([
            'project_id' => $project->id,
            'user_id'    => $colleague->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        TimeEntry::factory()->forUser($colleague->id)->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->forProject($other)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($project)->lasting(3600)->onDay(Carbon::today())->create();

        return $project->id;
    });

    expect(totalTrackedPayload($user, ['project' => $projectId, 'person' => $colleague->id])['hours'])->toBe(1.0);
});

test('another organization tracked time never reaches the total', function () {
    $user  = User::factory()->withOrganization()->create();
    $other = Organization::factory()->create();

    $other->run(function () {
        TimeEntry::factory()->lasting(36000)->onDay(Carbon::today())->create();
    });

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0);
});

test('the contributor count counts distinct members with tracked time', function () {
    $user       = User::factory()->withOrganization()->create();
    $colleagues = User::factory()->count(2)->create();

    foreach ($colleagues as $colleague) {
        $user->currentOrganization->users()->attach($colleague, ['role' => DefaultOrganizationRoles::MEMBER]);
    }

    $user->currentOrganization->run(function () use ($user, $colleagues) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        foreach ($colleagues as $colleague) {
            TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today())->create();
        }
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(3);
});

test('a member with several entries counts once', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->count(4)->create();
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(1);
});

test('a member whose time falls outside the range is not a contributor', function () {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role' => DefaultOrganizationRoles::MEMBER]);

    $user->currentOrganization->run(function () use ($user, $colleague) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today()->subDays(20))->create();
    });

    expect(totalTrackedPayload($user)['contributors'])->toBe(1);
});

test('a member whose tracked time was entirely removed is not a contributor', function () {
    $user      = User::factory()->withOrganization()->create();
    $colleague = User::factory()->create();
    $user->currentOrganization->users()->attach($colleague, ['role' => DefaultOrganizationRoles::MEMBER]);

    $user->currentOrganization->run(function () use ($user, $colleague) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($colleague->id)->lasting(3600)->onDay(Carbon::today())
            ->withDiscardedIdle(3600)->create();
    });

    $payload = totalTrackedPayload($user);

    expect($payload['contributors'])->toBe(1)
        ->and($payload['hours'])->toBe(1.0);
});

test('an organization with no tracked time reads zero on both figures', function () {
    $user = User::factory()->withOrganization()->create();

    expect(totalTrackedPayload($user))->toBe(['hours' => 0.0, 'contributors' => 0]);
});

test('filters that match nothing read zero rather than the unfiltered total', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    expect(totalTrackedPayload($user, ['role' => DefaultOrganizationRoles::ADMIN]))
        ->toBe(['hours' => 0.0, 'contributors' => 0]);
});

test('the total reports the hours of record rather than what was captured', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())
            ->withDiscardedIdle(1800)->create();
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(0.5);
});

test('the time of a deleted screenshot is excluded from the total', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(7200)->onDay(Carbon::today())->create();

        app(DeleteScreenshot::class)->handle(
            Screenshot::factory()->lasting(3600)->create(['time_entry_id' => $entry->id])
        );
    });

    expect(totalTrackedPayload($user)['hours'])->toBe(1.0);
});

test('two equal sessions differ by exactly the time removed from one of them', function () {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user) {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    $before = totalTrackedPayload($user)['hours'];

    $user->currentOrganization->run(function () use ($user) {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        app(DeleteScreenshot::class)->handle(
            Screenshot::factory()->lasting(1800)->create(['time_entry_id' => $entry->id])
        );
    });

    expect(totalTrackedPayload($user)['hours'] - $before)->toBe(0.5);
});
