<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\TaskTemplate;
use App\Models\TaskTemplateTask;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class TaskTemplateSeeder extends Seeder
{
    private const int TEMPLATE_COUNT = 5;

    private const int MIN_TASKS_PER_TEMPLATE = 2;

    private const int MAX_TASKS_PER_TEMPLATE = 8;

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
        $organization->run(function () {
            TaskTemplate::factory()
                ->count(self::TEMPLATE_COUNT)
                ->create()
                ->each(fn(TaskTemplate $taskTemplate) => $this->seedTasks($taskTemplate));
        });
    }

    private function seedTasks(TaskTemplate $taskTemplate): void
    {
        TaskTemplateTask::factory()
            ->count(random_int(self::MIN_TASKS_PER_TEMPLATE, self::MAX_TASKS_PER_TEMPLATE))
            ->create(['task_template_id' => $taskTemplate->id]);
    }
}
