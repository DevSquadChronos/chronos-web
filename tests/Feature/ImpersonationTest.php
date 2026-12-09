<?php

declare(strict_types = 1);

use App\Enums\Can;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

test('an impersonator sees the impersonated member organization, and only that one', function (): void {
    seedPermissions();

    $impersonator = User::factory()->withOrganization('Impersonator Org')->can(Can::Impersonate)->create();
    $ownOrg       = $impersonator->currentOrganization;

    $target    = User::factory()->withOrganization('Target Org', DefaultOrganizationRoles::MEMBER)->create();
    $targetOrg = $target->currentOrganization;

    $ownOrg->run(fn() => Project::factory()->create(['name' => 'Impersonator project']));
    $targetOrg->run(function () use ($targetOrg, $target): void {
        $project = Project::factory()->create(['name' => 'Target project']);
        attachToProject($targetOrg, $project, $target);
    });

    actingAs($impersonator)
        ->post(route('impersonation.store', ['user' => $target->id]))
        ->assertRedirect(route('home'));

    $this->get(route('dashboard.index', ['organization' => $targetOrg->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('auth.user.id', $target->id));

    $this->get(route('dashboard.index', ['organization' => $ownOrg->slug]))
        ->assertNotFound();

    $this->delete(route('impersonation.destroy'))->assertRedirect(route('home'));

    $this->get(route('dashboard.admin', ['organization' => $ownOrg->slug]))
        ->assertOk()
        ->assertInertia(fn($page) => $page->where('auth.user.id', $impersonator->id));
});

test('an impersonator cannot start another impersonation from inside one and end up signed in as the member in the middle', function (): void {
    seedPermissions();

    $impersonator = User::factory()->can(Can::Impersonate)->create();
    $middle       = User::factory()->can(Can::Impersonate)->create();
    $target       = User::factory()->create();

    actingAs($impersonator)
        ->post(route('impersonation.store', ['user' => $middle->id]))
        ->assertRedirect(route('home'));

    $this->post(route('impersonation.store', ['user' => $target->id]))->assertForbidden();

    $this->delete(route('impersonation.destroy'))->assertRedirect(route('home'));

    $this->get(route('profile.edit'))
        ->assertInertia(fn($page) => $page->where('auth.user.id', $impersonator->id));
});
