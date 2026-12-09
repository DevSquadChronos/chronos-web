<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\JiraSprintState;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Database\Factories\JiraTaskFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Local data to try the Reports "Estimates" tab and its CSV export.
 *
 * Run: ./vendor/bin/sail artisan db:seed --class=EstimatesReportSeeder
 *
 * It links the first project of the first organization to a Jira project and adds eight completed Jira tasks
 * across two sprints and two epics, with time tracked by three members. Tasks are completed on the eight days
 * before today, so use the "This month" period (or a date range when today is early in the month). Some tasks
 * run over their estimate, one has no tracked time and one has no sprint or epic.
 *
 * To try the emailed export, set ESTIMATES_EXPORT_SYNC_LIMIT=0 so every export is queued.
 *
 * Not part of DatabaseSeeder on purpose: it is demo data for a local environment.
 */
class EstimatesReportSeeder extends Seeder
{
    private const string PROJECT_KEY = 'CHR';

    /** @var array<string, string> */
    private const array EPICS = [
        'CHR-100' => 'Reports revamp',
        'CHR-200' => 'Desktop sync',
    ];

    /** @var list<array{key: string, name: string, points: float, trackedHours: float, sprint: ?string, epic: ?string, completedDaysAgo: int}> */
    private const array TASKS = [
        ['key' => 'CHR-101', 'name' => 'Estimates tab filters', 'points' => 3, 'trackedHours' => 5, 'sprint' => 'Sprint 12', 'epic' => 'CHR-100', 'completedDaysAgo' => 8],
        ['key' => 'CHR-102', 'name' => 'Estimates CSV export', 'points' => 5, 'trackedHours' => 14, 'sprint' => 'Sprint 12', 'epic' => 'CHR-100', 'completedDaysAgo' => 7],
        ['key' => 'CHR-103', 'name' => 'Empty state for reports', 'points' => 2, 'trackedHours' => 2, 'sprint' => 'Sprint 12', 'epic' => 'CHR-100', 'completedDaysAgo' => 6],
        ['key' => 'CHR-201', 'name' => 'Offline queue for time entries', 'points' => 8, 'trackedHours' => 10, 'sprint' => 'Sprint 12', 'epic' => 'CHR-200', 'completedDaysAgo' => 5],
        ['key' => 'CHR-202', 'name' => 'Retry failed uploads', 'points' => 1, 'trackedHours' => 3.5, 'sprint' => 'Sprint 12', 'epic' => 'CHR-200', 'completedDaysAgo' => 4],
        ['key' => 'CHR-203', 'name' => 'Sync status indicator', 'points' => 5, 'trackedHours' => 6, 'sprint' => 'Sprint 13', 'epic' => 'CHR-200', 'completedDaysAgo' => 2],
        ['key' => 'CHR-104', 'name' => 'Report column tooltips', 'points' => 3, 'trackedHours' => 0, 'sprint' => 'Sprint 13', 'epic' => 'CHR-100', 'completedDaysAgo' => 1],
        ['key' => 'CHR-301', 'name' => 'Update onboarding copy', 'points' => 2, 'trackedHours' => 4, 'sprint' => null, 'epic' => null, 'completedDaysAgo' => 3],
    ];

    private const int MEMBER_COUNT = 3;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('This seeder creates demo data and does not run in production.');

            return;
        }

        $organization = Organization::query()->orderBy('id')->firstOrFail();
        $ownerRoleId  = $organization->roleIdFor(DefaultOrganizationRoles::OWNER);

        /** @var User $owner */
        $owner = $organization->users()->wherePivot('role_id', $ownerRoleId)->firstOrFail();

        /** @var Collection<int, User> $members */
        $members = $organization->users()
            ->wherePivot('role_id', '!=', $ownerRoleId)
            ->wherePivotNull('deactivated_at')
            ->orderBy('users.id')
            ->limit(self::MEMBER_COUNT)
            ->get()
            ->values();

        if ($members->count() < self::MEMBER_COUNT) {
            $this->command?->error('The first organization needs at least ' . self::MEMBER_COUNT . ' active non-owner members. Run the full seeders first.');

            return;
        }

        $project = $organization->run(function () use ($owner, $members): ?Project {
            $project = Project::query()->orderBy('id')->first();

            if ($project === null || JiraProject::query()->where('key', self::PROJECT_KEY)->exists()) {
                return null;
            }

            $jiraProject = JiraProject::factory()
                ->for(JiraConnection::factory()->synced()->create(['connected_by_user_id' => $owner->id]))
                ->linkedTo($project)
                ->create(['key' => self::PROJECT_KEY, 'name' => 'Chronos']);

            foreach (self::TASKS as $index => $plan) {
                $this->createTask($jiraProject, $project, $members[$index % $members->count()], $plan);
            }

            return $project;
        });

        if ($project === null) {
            $this->command?->warn('Nothing seeded: the first organization has no project, or the estimates demo data already exists.');

            return;
        }

        $this->command?->info(sprintf(
            'Seeded %d Jira tasks on "%s" in "%s". Open /%s/reports?tab=estimates as %s.',
            count(self::TASKS),
            $project->name,
            $organization->slug,
            $organization->slug,
            $owner->email,
        ));
    }

    /** @param array{key: string, name: string, points: float, trackedHours: float, sprint: ?string, epic: ?string, completedDaysAgo: int} $plan */
    private function createTask(JiraProject $jiraProject, Project $project, User $member, array $plan): void
    {
        $completedAt = CarbonImmutable::now('UTC')->subDays($plan['completedDaysAgo'])->setTime(16, 0);

        $factory = JiraTask::factory()->for($jiraProject)->estimated($plan['points'])->completed($completedAt);

        if ($plan['sprint'] !== null) {
            $factory = $this->inSprint($factory, $plan['sprint']);
        }

        if ($plan['epic'] !== null) {
            $factory = $factory->inEpic($plan['epic'], self::EPICS[$plan['epic']]);
        }

        $jiraTask = $factory->create(['key' => $plan['key'], 'name' => $plan['name']]);
        $task     = Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]);

        if ($plan['trackedHours'] <= 0) {
            return;
        }

        $trackedSeconds = (int) ($plan['trackedHours'] * 3600);
        $startedAt      = $completedAt->subDay()->setTime(9, 0);

        TimeEntry::factory()->create([
            'user_id'          => $member->id,
            'project_id'       => $project->id,
            'task_id'          => $task->id,
            'started_at'       => $startedAt,
            'ended_at'         => $startedAt->addSeconds($trackedSeconds),
            'captured_seconds' => $trackedSeconds,
            'tracked_seconds'  => $trackedSeconds,
        ]);
    }

    private function inSprint(JiraTaskFactory $factory, string $sprint): JiraTaskFactory
    {
        $now = CarbonImmutable::now('UTC');

        return $sprint === 'Sprint 12'
            ? $factory->inSprint('12', $sprint, $now->subDays(15), JiraSprintState::Closed, $now->subDay())
            : $factory->inSprint('13', $sprint, $now->subDay());
    }
}
