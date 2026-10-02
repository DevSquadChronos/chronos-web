<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectSeeder extends Seeder
{
    private const int ACTIVE_PROJECT_COUNT = 15;

    private const int ARCHIVED_PROJECT_COUNT = 5;

    private const int MIN_MEMBERS_PER_PROJECT = 5;

    private const int MAX_MEMBERS_PER_PROJECT = 20;

    private const int MIN_TASKS_PER_PROJECT = 3;

    private const int MAX_TASKS_PER_PROJECT = 12;

    public function run(): void
    {
        /** @var Collection<int, Organization> $organizations */
        $organizations = Organization::query()->get();

        foreach ($organizations as $organization) {
            $this->seedOrganization($organization);
        }
    }

    private function seedOrganization(Organization $organization): void
    {
        /** @var Collection<int, int> $memberIds */
        $memberIds = $organization->users()->pluck('users.id');

        if ($memberIds->isEmpty()) {
            return;
        }

        $organization->run(function () use ($memberIds) {
            $projects = Project::factory()->count(self::ACTIVE_PROJECT_COUNT)->create()
                ->merge(Project::factory()->archived()->count(self::ARCHIVED_PROJECT_COUNT)->create());

            $projects->each(function (Project $project) use ($memberIds) {
                $this->attachMembers($project, $memberIds);
                $this->seedTasks($project);
            });
        });
    }

    /** @param Collection<int, int> $memberIds */
    private function attachMembers(Project $project, Collection $memberIds): void
    {
        $memberCount = $memberIds->count();
        $now         = now();

        $attachCount = $memberCount <= self::MIN_MEMBERS_PER_PROJECT
            ? $memberCount
            : random_int(self::MIN_MEMBERS_PER_PROJECT, min(self::MAX_MEMBERS_PER_PROJECT, $memberCount));

        DB::table('project_user')->insert(
            $memberIds
                ->random($attachCount)
                ->map(fn(int $userId) => [
                    'organization_id' => $project->organization_id,
                    'project_id'      => $project->id,
                    'user_id'         => $userId,
                    'created_at'      => $now,
                    'updated_at'      => $now,
                ])
                ->all()
        );
    }

    private function seedTasks(Project $project): void
    {
        /** @var Collection<int, int> $projectMemberIds */
        $projectMemberIds = DB::table('project_user')->where('project_id', $project->id)->pluck('user_id');

        Task::factory()
            ->count(random_int(self::MIN_TASKS_PER_PROJECT, self::MAX_TASKS_PER_PROJECT))
            ->create([
                'project_id' => $project->id,
            ])
            ->each(function (Task $task) use ($projectMemberIds) {
                $memberCount = $projectMemberIds->count();

                if ($memberCount === 0 || random_int(1, 3) === 1) {
                    return;
                }

                $assigneeCount = random_int(1, min(3, $memberCount));
                $assigneeIds   = $projectMemberIds->random($assigneeCount);
                $now           = now();

                $task->getConnection()->table('task_user')->insert(
                    $assigneeIds->map(fn(int $userId) => [
                        'task_id'    => $task->id,
                        'user_id'    => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all()
                );
            });
    }
}
