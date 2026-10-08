<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectSeeder extends Seeder
{
    /** @var array<string, string> */
    private const array ACTIVE_PROJECTS = [
        'Lumen Checkout'    => 'Headless checkout and payments flow for the Lumen storefront.',
        'Orbit CRM'         => 'Customer relationship platform for mid-size sales teams.',
        'Pulse Analytics'   => 'Product analytics dashboard with funnels and retention reports.',
        'Harbor Mobile App' => 'iOS and Android app for Harbor logistics drivers.',
        'Nimbus Docs'       => 'Collaborative documentation portal for internal teams.',
        'Atlas Booking'     => 'Appointment scheduling and booking engine for clinics.',
        'Beacon Support'    => 'Help desk with ticketing, macros and SLA tracking.',
        'Internal Ops'      => 'Non-billable internal work: meetings, hiring and onboarding.',
    ];

    /** @var array<string, string> */
    private const array ARCHIVED_PROJECTS = [
        'Legacy Website Redesign' => 'Marketing website rebuild delivered last year.',
        'Ember Payroll MVP'       => 'Payroll prototype paused after the discovery phase.',
        'Quartz Migration'        => 'One-off migration from the old monolith to Laravel.',
    ];

    /** @var array<string, string> */
    private const array TASKS = [
        'Daily Meeting'      => 'Daily stand-up with the squad.',
        'Planning Meeting'   => 'Sprint planning and backlog refinement.',
        'Planning the day'   => 'Reviewing priorities and organizing the day.',
        'KickOff'            => 'Project or feature kickoff with stakeholders.',
        'Meeting'            => 'General meetings with the client or the team.',
        'Design'             => 'UI/UX design, wireframes and prototypes.',
        'Development'        => 'Feature implementation.',
        'Bug Fixing'         => 'Investigating and fixing reported bugs.',
        'PR Review'          => 'Reviewing pull requests from teammates.',
        'QA'                 => 'Manual testing and quality assurance.',
        'Deploy'             => 'Release preparation and deployment.',
        'Product Management' => 'Writing stories, grooming and roadmap work.',
        'Research'           => 'Technical spikes and investigation.',
        'Documentation'      => 'Writing and updating project documentation.',
    ];

    private const int MIN_MEMBERS_PER_PROJECT = 5;

    private const int MAX_MEMBERS_PER_PROJECT = 20;

    private const int MIN_TASKS_PER_PROJECT = 5;

    private const int MAX_TASKS_PER_PROJECT = 10;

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
            $projects = $this->createProjects(self::ACTIVE_PROJECTS, Project::factory())
                ->merge($this->createProjects(self::ARCHIVED_PROJECTS, Project::factory()->archived()));

            $projects->each(function (Project $project) use ($memberIds) {
                $this->attachMembers($project, $memberIds);
                $this->seedTasks($project);
            });
        });
    }

    /**
     * @param array<string, string> $projects
     * @return Collection<int, Project>
     */
    private function createProjects(array $projects, ProjectFactory $factory): Collection
    {
        $created = collect();

        foreach ($projects as $name => $description) {
            $created->push($factory->createOne([
                'name'        => $name,
                'description' => $description,
            ]));
        }

        return $created;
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

        $titles = collect(array_keys(self::TASKS))
            ->random(random_int(self::MIN_TASKS_PER_PROJECT, self::MAX_TASKS_PER_PROJECT));

        $titles
            ->map(fn(string $title) => Task::factory()->createOne([
                'project_id'  => $project->id,
                'title'       => $title,
                'description' => self::TASKS[$title],
            ]))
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
