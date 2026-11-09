<?php

declare(strict_types = 1);

use App\Actions\Screencasts\DeleteScreencasts;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Carbon;

use function Pest\Laravel\actingAs;

/**
 * @param array<string, mixed> $query
 *
 * @return array<int, array{date: string, hours: float}>
 */
function hoursPerDayPayload(User $user, array $query = []): array
{
    $url = route('dashboard.admin', [
        'organization' => $user->currentOrganization->slug,
        ...$query,
    ]);

    $page = actingAs($user)->get($url)->viewData('page');

    /** @var array<int, array{date: string, hours: float}> $payload */
    $payload = actingAs($user)
        ->withHeaders([
            'X-Inertia-Version'           => $page['version'],
            'X-Inertia-Partial-Component' => 'dashboard/admin',
            'X-Inertia-Partial-Data'      => 'hoursPerDay',
        ])
        ->get($url)
        ->viewData('page')['props']['hoursPerDay'];

    return $payload;
}

/** @param array<int, array{date: string, hours: float}> $payload */
function hoursOnDay(array $payload, Carbon $day): ?float
{
    foreach ($payload as $point) {
        if ($point['date'] === $day->toDateString()) {
            return $point['hours'];
        }
    }

    return null;
}

test('the payload has one entry per day in the range, even with no tracked time at all', function (): void {
    $user = User::factory()->withOrganization()->create();

    $payload = hoursPerDayPayload($user);

    expect($payload)->toHaveCount(7)
        ->and(collect($payload)->pluck('hours')->unique()->all())->toBe([0.0]);
});

test('the payload spans exactly the requested range', function (): void {
    $user = User::factory()->withOrganization()->create();

    expect(hoursPerDayPayload($user, ['range' => 14]))->toHaveCount(14)
        ->and(hoursPerDayPayload($user, ['range' => 30]))->toHaveCount(30);
});

test('the entries are ordered chronologically from the oldest day to today', function (): void {
    $user = User::factory()->withOrganization()->create();

    $dates = collect(hoursPerDayPayload($user, ['range' => 7]))->pluck('date')->all();

    $expected = collect(range(6, 0))
        ->map(fn(int $daysAgo) => Carbon::today()->subDays($daysAgo)->toDateString())
        ->all();

    expect($dates)->toBe($expected);
});

test('several entries on the same day sum into that day total', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)->onDay(Carbon::today())->create();
    });

    expect(hoursOnDay(hoursPerDayPayload($user), Carbon::today()))->toBe(5.0);
});

test('a day with no tracked time reads zero at its own position, not a missing entry', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(4 * 3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->lasting(2 * 3600)->onDay(Carbon::today()->subDays(3))->create();
    });

    $payload = hoursPerDayPayload($user);

    expect(hoursOnDay($payload, Carbon::today()->subDays(1)))->toBe(0.0)
        ->and(hoursOnDay($payload, Carbon::today()->subDays(2)))->toBe(0.0)
        ->and(hoursOnDay($payload, Carbon::today()))->toBe(4.0)
        ->and(hoursOnDay($payload, Carbon::today()->subDays(3)))->toBe(2.0);
});

test('a day whose only tracked time was removed reads zero rather than the captured time', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        $entry = TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();

        app(DeleteScreencasts::class)->handle($user, $user, [Screenshot::factory()->lasting(3600)->create(['time_entry_id' => $entry->id])->id]);
    });

    expect(hoursOnDay(hoursPerDayPayload($user), Carbon::today()))->toBe(0.0);
});

test('the project filter narrows the total for each day', function (): void {
    $user = User::factory()->withOrganization()->create();

    $projectId = $user->currentOrganization->run(function () use ($user) {
        $counted = Project::factory()->create();
        $ignored = Project::factory()->create();

        TimeEntry::factory()->forUser($user->id)->forProject($counted)->lasting(3 * 3600)
            ->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($user->id)->forProject($ignored)->lasting(2 * 3600)
            ->onDay(Carbon::today())->create();

        return $counted->id;
    });

    expect(hoursOnDay(hoursPerDayPayload($user), Carbon::today()))->toBe(5.0)
        ->and(hoursOnDay(hoursPerDayPayload($user, ['project' => $projectId]), Carbon::today()))->toBe(3.0);
});

test('the role filter narrows the total to members holding that role', function (): void {
    $user      = User::factory()->withOrganization()->create();
    $developer = User::factory()->create();
    $user->currentOrganization->users()->attach($developer, ['role_id' => $user->currentOrganization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $user->currentOrganization->run(function () use ($user, $developer): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
        TimeEntry::factory()->forUser($developer->id)->lasting(1800)->onDay(Carbon::today())->create();
    });

    expect(hoursOnDay(hoursPerDayPayload($user, ['role' => [DefaultOrganizationRoles::MEMBER]]), Carbon::today()))
        ->toBe(0.5)
        ->and(hoursOnDay(hoursPerDayPayload($user, ['role' => [DefaultOrganizationRoles::OWNER]]), Carbon::today()))
        ->toBe(1.0);
});

test('filters that match nothing read all-zero rather than the unfiltered totals', function (): void {
    $user = User::factory()->withOrganization()->create();

    $user->currentOrganization->run(function () use ($user): void {
        TimeEntry::factory()->forUser($user->id)->lasting(3600)->onDay(Carbon::today())->create();
    });

    $payload = hoursPerDayPayload($user, ['role' => [DefaultOrganizationRoles::ADMIN]]);

    expect(collect($payload)->pluck('hours')->unique()->all())->toBe([0.0]);
});
