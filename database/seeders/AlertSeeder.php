<?php

declare(strict_types = 1);

namespace Database\Seeders;

use App\Enums\AlertRecipient;
use App\Models\Alert;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

class AlertSeeder extends Seeder
{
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
        /** @var Collection<int, User> $members */
        $members = $organization->users()->wherePivotNull('deactivated_at')->orderBy('users.id')->limit(2)->get();

        $organization->run(function () use ($members) {
            $projects   = Project::query()->active()->orderBy('id')->limit(3)->get();
            $memberRole = Role::query()->where('slug', DefaultOrganizationRoles::MEMBER)->firstOrFail();

            Alert::factory()->paused()->estimate([100])
                ->forProjects(...$projects->slice(2, 1)->all())
                ->forPeople(...$members->all())
                ->notifying(AlertRecipient::Member, AlertRecipient::Manager, AlertRecipient::Admin)
                ->create([
                    'name'       => 'Marketing over estimate',
                    'message'    => '{task} is over its {estimate} estimate. Talk to your manager before adding more time.',
                    'created_at' => now()->subDays(4),
                ]);

            Alert::factory()->idle(20, 2)
                ->forTeams($memberRole)
                ->create(['name' => 'Idle time today', 'created_at' => now()->subDays(3)]);

            Alert::factory()->estimate([50, 80, 100])
                ->forProjects(...$projects->take(2)->all())
                ->notifying(AlertRecipient::Member, AlertRecipient::Manager)
                ->create(['name' => 'Estimate warning', 'created_at' => now()->subDays(2)]);

            Alert::factory()->hourly(1)->create([
                'name'       => 'Hourly check-in',
                'message'    => 'You have added {hours} to {task}. Keep the description up to date.',
                'created_at' => now()->subDay(),
            ]);
        });
    }
}
