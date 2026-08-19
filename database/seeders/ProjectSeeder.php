<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\Project;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProjectSeeder extends Seeder
{
    private const int ACTIVE_PROJECT_COUNT = 15;

    private const int ARCHIVED_PROJECT_COUNT = 5;

    private const int MIN_MEMBERS_PER_PROJECT = 5;

    private const int MAX_MEMBERS_PER_PROJECT = 20;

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

            $projects->each(fn(Project $project) => $this->attachMembers($project, $memberIds));
        });
    }

    /** @param Collection<int, int> $memberIds */
    private function attachMembers(Project $project, Collection $memberIds): void
    {
        $maxMembers = max(self::MIN_MEMBERS_PER_PROJECT, min(self::MAX_MEMBERS_PER_PROJECT, $memberIds->count()));
        $now        = now();

        DB::table('project_user')->insert(
            $memberIds
                ->random(random_int(self::MIN_MEMBERS_PER_PROJECT, $maxMembers))
                ->map(fn(int $userId) => [
                    'project_id' => $project->id,
                    'user_id'    => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])
                ->all()
        );
    }
}
