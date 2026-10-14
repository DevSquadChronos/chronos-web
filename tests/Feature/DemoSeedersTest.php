<?php

declare(strict_types = 1);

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
use Database\Seeders\ProjectSeeder;
use Database\Seeders\TaskTemplateSeeder;
use Database\Seeders\TimeEntrySeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake();

    $this->organization = Organization::factory()->create();

    User::factory()->count(6)->create()->each(
        fn(User $user) => $this->organization->users()->attach($user, ['role_id' => $this->organization->roleIdFor(DefaultOrganizationRoles::MEMBER)])
    );
});

test('the project seeder creates a small set of named projects with named tasks', function () {
    $this->seed(ProjectSeeder::class);

    $this->organization->run(function () {
        expect(Project::query()->active()->count())->toBe(8)
            ->and(Project::query()->count())->toBe(11)
            ->and(Project::query()->pluck('name'))->toContain('Orbit CRM', 'Internal Ops')
            ->and(Task::query()->pluck('title')->unique()->diff([
                'Daily Meeting', 'Planning Meeting', 'Planning the day', 'KickOff', 'Meeting', 'Design', 'Development',
                'Bug Fixing', 'PR Review', 'QA', 'Deploy', 'Product Management', 'Research', 'Documentation',
            ]))->toBeEmpty();
    });
});

test('the time entry seeder reuses the seeded projects instead of creating new ones', function () {
    $this->seed(ProjectSeeder::class);

    $taskCount = $this->organization->run(fn() => Task::query()->count());

    $this->seed(TimeEntrySeeder::class);

    $this->organization->run(function () use ($taskCount) {
        expect(Project::query()->count())->toBe(11)
            ->and(Task::query()->count())->toBe($taskCount)
            ->and(Screenshot::withTrashed()->count())->toBeGreaterThan(0)
            ->and(UsbDeviceEvent::query()->count())->toBeGreaterThan(0)
            ->and(UsbVolumeFile::query()->count())->toBeGreaterThan(0)
            ->and(GitRemoteEvent::query()->count())->toBeGreaterThan(0)
            ->and(TrackingSession::query()->count())->toBe(TimeEntry::query()->whereNotNull('task_id')->count());
    });
});

test('the task template seeder creates named templates with named tasks', function () {
    $this->seed(TaskTemplateSeeder::class);

    $this->organization->run(function () {
        expect(TaskTemplate::query()->pluck('name')->all())
            ->toEqualCanonicalizing(['Standard Squad', 'Discovery Phase', 'Maintenance & Support', 'Design Team', 'Internal']);
    });
});
