<?php

declare(strict_types = 1);

use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\User;

test('project memberships are read only within the current organization', function (): void {
    $member              = User::factory()->create();
    $currentOrganization = User::factory()->withOrganization()->create()->currentOrganization;
    $foreignOrganization = User::factory()->withOrganization()->create()->currentOrganization;

    $currentProject = $currentOrganization->run(fn() => Project::factory()->create());
    $foreignProject = $foreignOrganization->run(fn() => Project::factory()->create());

    ProjectUser::factory()->create(['project_id' => $currentProject->id, 'user_id' => $member->id]);
    ProjectUser::factory()->create(['project_id' => $foreignProject->id, 'user_id' => $member->id]);

    $projectIds = $currentOrganization->run(fn() => ProjectUser::query()->where('user_id', $member->id)->pluck('project_id')->all());

    expect($projectIds)->toBe([$currentProject->id]);
});
