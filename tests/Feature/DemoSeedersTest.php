<?php

declare(strict_types = 1);

use App\Enums\TimeEntrySource;
use App\Models\Activity;
use App\Models\Alert;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TaskTemplate;
use App\Models\TimeEntry;
use App\Models\TrackingSession;
use App\Models\UsbDeviceEvent;
use App\Models\UsbVolumeFile;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Database\Seeders\AlertSeeder;
use Database\Seeders\ProjectSeeder;
use Database\Seeders\ReportsOverviewSeeder;
use Database\Seeders\TaskTemplateSeeder;
use Database\Seeders\TimeEntrySeeder;
use Database\Seeders\UserDashboardSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake();

    $this->organization = Organization::factory()->create();

    User::factory()->count(6)->create()->each(
        fn(User $user) => $this->organization->users()->attach($user, ['role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );
});

test('the project seeder creates a small set of named projects with named tasks', function (): void {
    $this->seed(ProjectSeeder::class);

    $this->organization->run(function (): void {
        expect(Project::query()->active()->count())->toBe(8)
            ->and(Project::query()->count())->toBe(11)
            ->and(Project::query()->pluck('name'))->toContain('Orbit CRM', 'Internal Ops')
            ->and(Task::query()->pluck('title')->unique()->diff([
                'Daily Meeting', 'Planning Meeting', 'Planning the day', 'KickOff', 'Meeting', 'Design', 'Development',
                'Bug Fixing', 'PR Review', 'QA', 'Deploy', 'Product Management', 'Research', 'Documentation',
            ]))->toBeEmpty();
    });
});

test('the time entry seeder reuses the seeded projects instead of creating new ones', function (): void {
    $this->seed(ProjectSeeder::class);

    $taskCount = $this->organization->run(fn() => Task::query()->count());

    $this->seed(TimeEntrySeeder::class);

    $this->organization->run(function () use ($taskCount): void {
        expect(Project::query()->count())->toBe(11)
            ->and(Task::query()->count())->toBe($taskCount)
            ->and(Screenshot::withTrashed()->count())->toBeGreaterThan(0)
            ->and(UsbDeviceEvent::query()->count())->toBeGreaterThan(0)
            ->and(UsbVolumeFile::query()->count())->toBeGreaterThan(0)
            ->and(GitRemoteEvent::query()->count())->toBeGreaterThan(0)
            ->and(TrackingSession::query()->count())->toBe(TimeEntry::query()->whereNotNull('task_id')->count());
    });
});

test('the task template seeder creates named templates with named tasks', function (): void {
    $this->seed(TaskTemplateSeeder::class);

    $this->organization->run(function (): void {
        expect(TaskTemplate::query()->pluck('name')->all())
            ->toEqualCanonicalizing(['Standard Squad', 'Discovery Phase', 'Maintenance & Support', 'Design Team', 'Internal']);
    });
});

test('the alert seeder creates the four prototype alerts, newest first', function (): void {
    $this->seed([ProjectSeeder::class, AlertSeeder::class]);

    $this->organization->run(function (): void {
        expect(Alert::query()->latest()->pluck('name')->all())
            ->toBe(['Hourly check-in', 'Estimate warning', 'Idle time today', 'Marketing over estimate'])
            ->and(Alert::query()->active()->count())->toBe(3)
            ->and(Alert::query()->where('name', 'Estimate warning')->firstOrFail()->project_ids)->toHaveCount(2)
            ->and(Alert::query()->where('name', 'Marketing over estimate')->firstOrFail()->member_ids)->toHaveCount(2);
    });
});

test('the user dashboard seeder fills the dev account with tracked time, screencasts and idle samples', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 22:00:00', 'UTC'));
    $this->seed(ProjectSeeder::class);

    $dev = User::factory()->create([
        'email'                   => 'dev@devsquad.com',
        'timezone'                => 'UTC',
        'current_organization_id' => $this->organization->id,
    ]);
    $this->organization->users()->attach($dev, ['role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    $this->seed(UserDashboardSeeder::class);

    $totals = fn() => $this->organization->run(fn() => [
        'entries'     => TimeEntry::query()->where('user_id', $dev->id)->count(),
        'manual'      => TimeEntry::query()->where('user_id', $dev->id)->whereNotNull('manually_adjusted_at')->count(),
        'screenshots' => Screenshot::query()->whereNotNull('path')->count(),
        'idle'        => Activity::query()->where('mouse_activity_percent', 0)->where('keyboard_activity_percent', 0)->count(),
        'others'      => TimeEntry::query()->where('user_id', '!=', $dev->id)->count(),
    ]);

    $first = $totals();

    expect($first['entries'])->toBeGreaterThan(0)
        ->and($first['manual'])->toBeGreaterThan(0)
        ->and($first['screenshots'])->toBeGreaterThan(0)
        ->and($first['idle'])->toBeGreaterThan(0)
        ->and($first['others'])->toBe(0)
        ->and(Storage::allFiles())->toHaveCount(8);

    $this->seed(UserDashboardSeeder::class);

    expect($totals())->toBe($first);
});

test('the user dashboard seeder does nothing without the dev account', function (): void {
    $this->seed(ProjectSeeder::class);
    $this->seed(UserDashboardSeeder::class);

    $this->organization->run(fn() => expect(TimeEntry::query()->count())->toBe(0));
});

test('the reports overview seeder fills every active member under one demo project and can run again', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 22:00:00', 'UTC'));

    $dev = User::factory()->create([
        'email'                   => 'dev@devsquad.com',
        'timezone'                => 'UTC',
        'current_organization_id' => $this->organization->id,
    ]);
    $this->organization->users()->attach($dev, ['role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::OWNER)]);

    $other = $this->organization->run(fn() => Project::factory()->create());
    userDashboardEntry($this->organization, $dev, CarbonImmutable::parse('2026-10-27 10:00:00', 'UTC'), 3600, ['project_id' => $other->id]);

    $this->seed(ReportsOverviewSeeder::class);

    $totals = fn() => $this->organization->run(fn() => [
        'people'   => TimeEntry::query()->whereHas('project', fn($query) => $query->where('name', 'Reports demo'))->distinct()->count('user_id'),
        'entries'  => TimeEntry::query()->count(),
        'sessions' => TrackingSession::query()->count(),
        'samples'  => Activity::query()->count(),
        'devOn27'  => TimeEntry::query()->where('user_id', $dev->id)->where('started_at', '>=', '2026-10-27 00:00:00')->where('started_at', '<', '2026-10-28 00:00:00')->count(),
        'manual'   => TimeEntry::query()->where('source', TimeEntrySource::Manual)->whereNotNull('manually_adjusted_at')->count(),
        'ptoDays'  => TimeEntry::query()->where('source', TimeEntrySource::Pto)->pluck('started_at')->map(fn($startedAt) => $startedAt->toDateString())->all(),
    ]);

    $first = $totals();

    expect($first['people'])->toBe(7)
        ->and($first['samples'])->toBeGreaterThan(0)
        ->and($first['devOn27'])->toBe(1)
        ->and($first['manual'])->toBeGreaterThan(10)
        ->and($first['ptoDays'])->toBe(['2026-10-21', '2026-10-21']);

    $this->seed(ReportsOverviewSeeder::class);

    expect($totals())->toBe($first);
});
