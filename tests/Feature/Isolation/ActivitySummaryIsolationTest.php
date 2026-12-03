<?php

declare(strict_types = 1);

use App\Actions\ActivitySummary\ReadActivitySlots;
use App\Models\Activity;
use App\Models\ActivitySlot;
use App\Models\ActivitySummaryRefresh;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

test('a person working in two organizations is summarized, refreshed and read separately in each', function (): void {
    ['organization' => $organizationA, 'project' => $projectA] = reportsOrganization();
    $organizationB                                             = User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create()->currentOrganization;
    $projectB                                                  = $organizationB->run(fn() => Project::factory()->create(['name' => 'Borealis']));

    $person = reportsMember($organizationA, 'Dana Double');
    $organizationB->users()->attach($person, ['role_id' => $organizationB->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $sessionA = baselineSession($organizationA, $person, $projectA);
    trackActivity($sessionA, '2026-10-20 10:00', 10, 80);
    trackActivity(baselineSession($organizationB, $person, $projectB), '2026-10-20 10:00', 20, 20);

    summarizeActivityUntil($organizationA, '2026-10-29 00:00:00');
    $organizationA->run(fn() => Activity::factory()->forSession($sessionA)->create(['captured_at' => '2026-10-20 11:00:00']));

    $read = $organizationA->run(fn() => DB::query()->fromSub(app(ReadActivitySlots::class)->handle(
        $organizationA->fresh() ?? $organizationA,
        [$person->id],
        CarbonImmutable::parse('2026-10-19', 'UTC'),
        CarbonImmutable::parse('2026-10-29', 'UTC'),
        fn(Builder $slots) => $slots->selectRaw('SUM(samples) as samples'),
    ), 'parts')->sum('samples'));

    expect((int) $read)->toBe(11)
        ->and($organizationB->run(fn() => ActivitySlot::query()->count()))->toBe(0)
        ->and($organizationB->run(fn() => ActivitySummaryRefresh::query()->count()))->toBe(0)
        ->and(DB::table('activity_slots')->where('organization_id', $organizationB->id)->count())->toBe(0)
        ->and((int) DB::table('activity_focus_runs')->where('organization_id', $organizationA->id)->sum('seconds'))->toBe(11 * 60)
        ->and(DB::table('activity_focus_runs')->where('organization_id', $organizationB->id)->count())->toBe(0)
        ->and($organizationB->fresh()?->activity_summarized_until)->toBeNull();
});
