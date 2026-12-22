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
    /** @var array<string, array{description: string, tasks: array<string, string>}> */
    private const array TEMPLATES = [
        'Standard Squad' => [
            'description' => 'Default tasks for a regular development squad.',
            'tasks'       => [
                'Daily Meeting'    => 'Daily stand-up with the squad.',
                'Planning Meeting' => 'Sprint planning and backlog refinement.',
                'Development'      => 'Feature implementation.',
                'PR Review'        => 'Reviewing pull requests from teammates.',
                'QA'               => 'Manual testing and quality assurance.',
                'Deploy'           => 'Release preparation and deployment.',
            ],
        ],
        'Discovery Phase' => [
            'description' => 'Tasks for the discovery and scoping of a new project.',
            'tasks'       => [
                'KickOff'            => 'Project kickoff with stakeholders.',
                'Meeting'            => 'Discovery sessions with the client.',
                'Research'           => 'Technical spikes and investigation.',
                'Design'             => 'Wireframes and prototypes.',
                'Product Management' => 'Writing stories and defining the roadmap.',
            ],
        ],
        'Maintenance & Support' => [
            'description' => 'Ongoing maintenance work after go-live.',
            'tasks'       => [
                'Bug Fixing'       => 'Investigating and fixing reported bugs.',
                'Support'          => 'Answering client questions and tickets.',
                'Planning the day' => 'Reviewing priorities and organizing the day.',
                'Deploy'           => 'Hotfix and release deployments.',
            ],
        ],
        'Design Team' => [
            'description' => 'Tasks for product designers.',
            'tasks'       => [
                'Daily Meeting' => 'Daily stand-up with the squad.',
                'Design'        => 'UI/UX design, wireframes and prototypes.',
                'Design Review' => 'Reviewing designs with the team and the client.',
                'Research'      => 'User research and benchmarking.',
            ],
        ],
        'Internal' => [
            'description' => 'Non-billable internal activities.',
            'tasks'       => [
                'Meeting'       => 'Internal meetings.',
                'Onboarding'    => 'Onboarding new teammates.',
                'Interview'     => 'Hiring interviews.',
                'Training'      => 'Courses, workshops and studying.',
                'Documentation' => 'Writing and updating internal documentation.',
            ],
        ],
    ];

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
        $organization->run(function (): void {
            foreach (self::TEMPLATES as $name => $template) {
                $taskTemplate = TaskTemplate::factory()->create([
                    'name'        => $name,
                    'description' => $template['description'],
                ]);

                $this->seedTasks($taskTemplate, $template['tasks']);
            }
        });
    }

    /** @param array<string, string> $tasks */
    private function seedTasks(TaskTemplate $taskTemplate, array $tasks): void
    {
        foreach ($tasks as $title => $description) {
            TaskTemplateTask::factory()->create([
                'task_template_id' => $taskTemplate->id,
                'title'            => $title,
                'description'      => $description,
            ]);
        }
    }
}
